<?php
namespace verbb\wishlist\elements;

use verbb\wishlist\Wishlist;
use verbb\wishlist\helpers\UrlHelper;
use verbb\wishlist\elements\db\ItemQuery;
use verbb\wishlist\models\ListType;
use verbb\wishlist\records\Item as ItemRecord;

use Craft;
use craft\base\Element;
use craft\base\ElementInterface;
use craft\db\Query;
use craft\elements\actions\Delete;
use craft\elements\actions\Duplicate;
use craft\elements\db\EagerLoadPlan;
use craft\elements\User;
use craft\helpers\ArrayHelper;
use craft\helpers\Json;
use craft\helpers\StringHelper;
use craft\models\FieldLayout;
use craft\web\UploadedFile;

use yii\base\Exception;

class Item extends Element
{
    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('wishlist', 'Wishlist Item');
    }

    public static function refHandle(): ?string
    {
        return 'wishlistItem';
    }

    public static function trackChanges(): bool
    {
        return true;
    }

    public static function hasStatuses(): bool
    {
        return true;
    }

    public static function find(): ItemQuery
    {
        return new ItemQuery(static::class);
    }

    public static function defineSources(?string $context = null): array
    {
        $listTypeIds = Wishlist::$plugin->getListTypes()->getEditableListTypeIds();

        if (!$listTypeIds) {
            return [];
        }

        return [
            [
                'key' => '*',
                'label' => Craft::t('wishlist', 'All items'),
                'criteria' => ['listTypeId' => $listTypeIds],
                'defaultSort' => ['dateCreated', 'desc'],
            ],
        ];
    }

    public static function gqlTypeNameByContext(mixed $context): string
    {
        return 'Item';
    }

    public static function actions(string $source): array
    {
        $actions = parent::actions($source);

        // Craft's Duplicate action makes a second item for the same element, site and options, so only offer it when lists allow that
        if (!Wishlist::$plugin->getSettings()->allowDuplicates) {
            $actions = array_values(array_filter($actions, fn($action) => $action !== Duplicate::class));
        }

        return $actions;
    }

    protected static function defineActions(?string $source = null): array
    {
        $actions = [];

        $actions[] = Craft::$app->getElements()->createAction([
            'type' => Delete::class,
            'confirmationMessage' => Craft::t('wishlist', 'Are you sure you want to delete the selected items?'),
            'successMessage' => Craft::t('wishlist', 'Items deleted.'),
        ]);

        return $actions;
    }

    protected static function defineSearchableAttributes(): array
    {
        return ['title', 'elementClass'];
    }

    protected static function defineSortOptions(): array
    {
        return [
            [
                'label' => Craft::t('app', 'Title'),
                'orderBy' => 'elementTitle',
                'attribute' => 'title',
            ],
            [
                'label' => Craft::t('app', 'Type'),
                'orderBy' => 'elementClass',
                'attribute' => 'elementClass',
            ],
            [
                'label' => Craft::t('app', 'Date Created'),
                'orderBy' => 'dateCreated',
                'defaultDir' => 'desc',
            ],
            [
                'label' => Craft::t('app', 'Date Updated'),
                'orderBy' => 'dateUpdated',
                'defaultDir' => 'desc',
            ],
            [
                'label' => Craft::t('app', 'ID'),
                'orderBy' => 'id',
            ],
        ];
    }

    protected static function defineTableAttributes(): array
    {
        return array_merge(parent::defineTableAttributes(), [
            'elementClass' => ['label' => Craft::t('app', 'Type')],
        ]);
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        $attributes = [];

        $attributes[] = 'title';
        $attributes[] = 'elementClass';
        $attributes[] = 'dateCreated';

        return $attributes;
    }

    public static function eagerLoadingMap(array $sourceElements, string $handle): array|false|null
    {
        if ($handle === 'element') {
            // Get the source element IDs
            $sourceElementIds = ArrayHelper::getColumn($sourceElements, 'id');

            $map = (new Query())
                ->select(['id as source', 'elementId as target'])
                ->from(['{{%wishlist_items}}'])
                ->where(['and', ['id' => $sourceElementIds], ['not', ['elementId' => null]]])
                ->all();

            // This isn't amazing, but its benefit is pretty considerable. The thinking here is that its
            // unlikely you'll be fetching comments across multiple different element types
            $firstElement = $sourceElements[0] ?? [];

            if (!$firstElement) {
                return null;
            }

            // Skip eager-loading when the element type is no longer available, such as when its plugin was removed
            if (!self::_isAvailableElementType($firstElement->elementClass)) {
                return null;
            }

            // Items aren't localized, so Craft would otherwise load every element in the primary site. Load them in
            // each site the items were added from instead, and `setEagerLoadedElements()` picks the item's own site.
            $siteIds = array_values(array_unique(array_map(fn(Item $item) => $item->_getElementSiteId(), $sourceElements)));

            return [
                'elementType' => $firstElement->elementClass,
                'map' => $map,
                'criteria' => ['siteId' => $siteIds],
            ];
        }

        return parent::eagerLoadingMap($sourceElements, $handle);
    }

    private static function _isAvailableElementType(?string $elementClass): bool
    {
        // A disabled plugin's classes can still autoload, so check the registered element types rather than `class_exists()`
        return $elementClass && in_array($elementClass, Craft::$app->getElements()->getAllElementTypes(), true);
    }


    // Properties
    // =========================================================================

    public ?int $id = null;
    public ?int $elementId = null;
    public ?int $elementSiteId = null;
    public ?string $elementClass = null;
    public ?int $listId = null;

    private ?ElementInterface $_element = null;
    private ?string $_elementTitle = null;
    private ?ListElement $_list = null;
    private ?int $_listTypeId = null;
    private ?int $_queriedListId = null;
    private ?FieldLayout $_fieldLayout = null;
    private array $_listItemIds = [];
    private array $_options = [];


    // Public Methods
    // =========================================================================

    public function init(): void
    {
        parent::init();

        $this->title = $this->getElementTitle();

        // Handle deprecated elements
        if ($this->elementClass === 'craft\elements\MatrixBlock') {
            $this->elementClass = 'craft\elements\Entry';
        }

        // The list type from an item query only applies while the item is in the list it was queried from
        $this->_queriedListId = $this->listId;
    }

    public function canView(User $user): bool
    {
        return $this->_canManage($user, 'canView');
    }

    public function canSave(User $user): bool
    {
        return $this->_canManage($user, 'canSave');
    }

    public function canDuplicate(User $user): bool
    {
        return $this->_canManage($user, 'canDuplicate');
    }

    public function canDelete(User $user): bool
    {
        return $this->_canManage($user, 'canDelete');
    }

    public function canCreateDrafts(User $user): bool
    {
        return true;
    }

    public function getElementTitle(): ?string
    {
        if ($this->_elementTitle !== null) {
            return $this->_elementTitle;
        }

        if ($element = $this->getElement()) {
            return $element->title;
        }

        return null;
    }

    public function setElementTitle($value): void
    {
        $this->_elementTitle = $value;
    }

    public function getElement(): ?ElementInterface
    {
        if ($this->_element !== null) {
            return $this->_element;
        }

        if ($this->elementId === null) {
            return null;
        }

        return $this->_element = Craft::$app->getElements()->getElementById($this->elementId, $this->elementClass, $this->elementSiteId);
    }

    public function setElement(?ElementInterface $element = null): void
    {
        $this->_element = $element;
    }

    public function getList(): ?ListElement
    {
        if ($this->_list !== null) {
            return $this->_list;
        }

        if ($this->listId === null) {
            return null;
        }

        $list = Wishlist::$plugin->getLists()->getListById($this->listId);

        if (!$list) {
            return null;
        }

        return $this->_list = $list;
    }

    public function setListTypeId(?int $value): void
    {
        $this->_listTypeId = $value;
    }

    public function getElementDisplay(): ?string
    {
        // The element type's plugin may have been disabled or removed since the item was saved
        if (!self::_isAvailableElementType($this->elementClass)) {
            return null;
        }

        return $this->elementClass::displayName();
    }

    public function getFieldLayout(): ?FieldLayout
    {
        if ($this->_fieldLayout !== null) {
            return $this->_fieldLayout;
        }

        if ($listType = $this->_getListType()) {
            return $this->_fieldLayout = $listType->getItemFieldLayout();
        }

        return $this->_fieldLayout = parent::getFieldLayout();
    }

    public function setEagerLoadedElements(string $handle, array $elements, EagerLoadPlan $plan): void
    {
        if ($handle === 'element') {
            $this->_element = $this->_getEagerLoadedElement($elements, $plan);
        } else {
            parent::setEagerLoadedElements($handle, $elements, $plan);
        }
    }

    public function getInList(?ListElement $list = null): bool
    {
        // Default to searching in the same list
        $list = $list ?? $this->getList();

        // An unsaved list has no items, and the query below would ignore its empty ID and search every list
        if (!$list?->id) {
            return false;
        }

        // Find the exact matching item. Once its element has been deleted, an item can only match itself.
        $existingItem = Item::find()
            ->id($this->elementId ? null : ($this->getCanonicalId() ?? false))
            ->elementId($this->elementId)
            ->elementSiteId($this->elementSiteId)
            ->listId($list->id)
            ->optionsSignature($this->getOptionsSignature())
            ->one();

        return (bool)$existingItem;
    }

    public function getOptions(): array
    {
        return $this->_options;
    }

    public function setOptions(string|array $options): void
    {
        $options = Json::decodeIfJson($options);

        if (!is_array($options)) {
            $options = [];
        }

        $this->_options = $options;
    }

    public function getOptionsSignature(): string
    {
        return Wishlist::$plugin->getItems()->getOptionsSignature($this->_options);
    }

    public function setOptionsSignature($value): void
    {
        // Read-only value, but method exists to prevent query errors
    }

    public function setFieldValuesFromRequest(string $paramNamespace = ''): void
    {
        $this->setFieldParamNamespace($paramNamespace);
        $values = Craft::$app->getRequest()->getParam($paramNamespace, []);

        foreach ($this->fieldLayoutFields() as $field) {
            // Do we have any post data for this field?
            if (isset($values[$field->handle])) {
                $value = $values[$field->handle];
            } elseif (!empty($this->getFieldParamNamespace()) && UploadedFile::getInstancesByName($this->getFieldParamNamespace() . '.' . $field->handle)) {
                // A file was uploaded for this field
                $value = null;
            } else {
                continue;
            }

            $this->setFieldValueFromRequest($field->handle, $value);
        }
    }

    public function getGqlTypeName(): string
    {
        return static::gqlTypeNameByContext($this);
    }

    public function getAddUrl(array $params = []): ?string
    {
        $element = $this->getElement();

        if (!$element) {
            return null;
        }

        return UrlHelper::addUrl($element, $params);
    }

    public function getToggleUrl(array $params = []): ?string
    {
        $element = $this->getElement();

        if (!$element) {
            return null;
        }

        return UrlHelper::toggleUrl($element, $params);
    }

    public function getRemoveUrl(array $params = []): ?string
    {
        $element = $this->getElement();

        if (!$element) {
            return null;
        }

        // Include the item's list, otherwise the remove action looks in the visitor's default list and can't find items
        // from other lists or list types. Passed params still take precedence.
        $params = array_merge(['itemId' => $this->id, 'listId' => $this->listId], $params);

        return UrlHelper::removeUrl($element, $params);
    }

    public function mergeCanonicalChanges(): void
    {
        parent::mergeCanonicalChanges();

        // Craft would read `options` from a custom field with that handle, so merge the item's own options here instead
        if ($this->isAttributeOutdated('optionsSignature') && !$this->isAttributeModified('optionsSignature')) {
            $this->setOptions($this->getCanonical()->getOptions());
        }
    }

    public function afterSave(bool $isNew): void
    {
        $previousListId = null;

        // Get the node record
        if (!$isNew) {
            $record = ItemRecord::findOne($this->id);

            if (!$record) {
                throw new Exception('Invalid node ID: ' . $this->id);
            }

            $previousListId = (int)$record->listId;
        } else {
            $record = new ItemRecord();
            $record->id = $this->id;

            // Item queries read the date from this record, so keep it in step with the element, which may have an imported date
            $record->dateCreated = $this->dateCreated;
        }

        $record->elementId = $this->elementId;
        $record->elementSiteId = $this->elementSiteId;
        $record->elementClass = $this->elementClass;
        $record->listId = $this->listId;

        $options = $this->getOptions();

        // A database without 4-byte character support can't store emoji. Store them as JSON escape codes there, which decode
        // back to the same options. The signature always uses the original options, so it's the same for every database.
        if (!Craft::$app->getDb()->getSupportsMb4()) {
            $options = StringHelper::replaceMb4(Json::encode($options), fn(string $char) => trim(Json::encode($char, 0), '"'));
        }

        $record->options = $options;
        $record->optionsSignature = $this->getOptionsSignature();

        // Record which attributes changed, so Craft can merge them into the item's drafts. Applying a draft would
        // otherwise put back the values from when it was created. `options` are covered by their signature.
        $dirtyAttributes = array_keys($record->getDirtyAttributes([
            'elementId',
            'elementSiteId',
            'elementClass',
            'listId',
            'optionsSignature',
        ]));

        $record->save(false);

        $this->setDirtyAttributes($dirtyAttributes);

        $this->id = $record->id;

        // Permission checks need to use the item as it's now stored
        Wishlist::$plugin->getLists()->clearStoredLists();
        Wishlist::$plugin->getLists()->clearSavedElements();

        parent::afterSave($isNew);

        $hasMoved = $previousListId && $previousListId !== $this->listId;

        // A bulk resave isn't activity unless it moves the item, but it can still change what the list's cached output shows
        if ($this->resaving && !$hasMoved) {
            Wishlist::$plugin->getPdf()->invalidateListCache($this->listId);
            Wishlist::$plugin->getLists()->clearSavedElements();

            return;
        }

        // Item changes keep the parent list active for guest-retention decisions.
        Wishlist::$plugin->getLists()->touchList($this->listId);

        if ($hasMoved) {
            Wishlist::$plugin->getLists()->touchList($previousListId);
        }
    }

    public function afterDelete(): void
    {
        Wishlist::$plugin->getLists()->clearStoredLists();
        Wishlist::$plugin->getLists()->clearSavedElements();

        parent::afterDelete();

        Wishlist::$plugin->getLists()->touchList($this->listId);
    }

    public function afterRestore(): void
    {
        Wishlist::$plugin->getLists()->clearSavedElements();

        parent::afterRestore();
    }


    // Protected Methods
    // =========================================================================

    protected function cpEditUrl(): ?string
    {
        // The item edit page doesn't handle drafts, so a draft links to the item it belongs to
        return UrlHelper::cpUrl('wishlist/lists/' . $this->_getListType()->handle . '/' . $this->listId . '/items/' . $this->getCanonicalId());
    }

    protected function attributeHtml(string $attribute): string
    {
        if ($attribute == 'elementClass') {
            // Items saved without an element class (such as control panel items from earlier versions) show an empty cell.
            return $this->getElementDisplay() ?? '';
        }

        return parent::attributeHtml($attribute);
    }

    protected function searchKeywords(string $attribute): string
    {
        // A new item is given its element after it's created, so its title isn't set. Craft normally indexes a copy
        // loaded from the database, which has one, but in the console it indexes the item that was just saved. The title can
        // be an empty string by then, because Craft trims it when it validates the item.
        if ($attribute === 'title' && ($this->title === null || $this->title === '')) {
            return (string)$this->getElementTitle();
        }

        return parent::searchKeywords($attribute);
    }

    private function _getListType(): ?ListType
    {
        // Use the list type from the item query where possible, as loading the list costs a query for every item
        if ($this->_list === null && $this->_listTypeId && $this->listId === $this->_queriedListId) {
            if ($listType = Wishlist::$plugin->getListTypes()->getListTypeById($this->_listTypeId)) {
                return $listType;
            }
        }

        return $this->getList()?->getType();
    }

    private function _canManage(User $user, string $method): bool
    {
        $listIds = [$this->listId];

        if ($this->id) {
            $storedListId = Wishlist::$plugin->getLists()->getStoredListId($this->id);

            if (!$storedListId) {
                return false;
            }

            $listIds[] = $storedListId;
        }

        foreach (array_unique($listIds) as $listId) {
            if (!$listId) {
                return false;
            }

            $list = Wishlist::$plugin->getLists()->getStoredList($listId);

            if (!$list || !$list->{$method}($user)) {
                return false;
            }
        }

        return true;
    }

    private function _getElementSiteId(): int
    {
        // Match `getElement()`, where `getElementById()` falls back to the current site
        return $this->elementSiteId ?? Craft::$app->getSites()->getCurrentSite()->id;
    }

    private function _getEagerLoadedElement(array $elements, EagerLoadPlan $plan): ?ElementInterface
    {
        // Keep the first result when the template asked for a specific site
        if (isset($plan->criteria['siteId']) || isset($plan->criteria['site'])) {
            return $elements[0] ?? null;
        }

        // Elements come back in every site the eager-loaded items were added from. Use the one in this item's site.
        // Elements that aren't localized only exist in the primary site. With no match, `getElement()` loads it lazily.
        $siteId = $this->_getElementSiteId();

        foreach ($elements as $element) {
            if ($element->siteId === $siteId || !$element::isLocalized()) {
                return $element;
            }
        }

        return null;
    }
}
