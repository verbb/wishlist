<?php
namespace verbb\wishlist\elements;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\db\ItemQuery;
use verbb\wishlist\elements\db\ListQuery;
use verbb\wishlist\helpers\UrlHelper;
use verbb\wishlist\models\ListType;
use verbb\wishlist\records\ListRecord;

use Craft;
use craft\base\Element;
use craft\base\ElementInterface;
use craft\db\Query;
use craft\elements\actions\Delete;
use craft\elements\db\EagerLoadPlan;
use craft\elements\db\ElementQueryInterface;
use craft\elements\User;
use craft\helpers\ArrayHelper;
use craft\helpers\Cp;
use craft\models\FieldLayout;
use craft\web\UploadedFile;

use yii\base\Exception;

class ListElement extends Element
{
    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('wishlist', 'Wishlist List');
    }

    public static function trackChanges(): bool
    {
        return true;
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    public static function hasStatuses(): bool
    {
        return true;
    }

    public static function defineSources(string $context = null): array
    {
        $listTypes = Wishlist::$plugin->getListTypes()->getEditableListTypes();

        if (!$listTypes) {
            return [];
        }

        $listTypeIds = [];

        foreach ($listTypes as $listType) {
            $listTypeIds[] = $listType->id;
        }

        $sources = [
            [
                'key' => '*',
                'label' => Craft::t('wishlist', 'All lists'),
                'criteria' => [
                    'typeId' => $listTypeIds,
                    'editable' => true,
                ],
                'defaultSort' => ['postDate', 'desc'],
            ],
        ];

        $sources[] = ['heading' => Craft::t('wishlist', 'List Types')];

        foreach ($listTypes as $listType) {
            $key = 'listType:' . $listType->uid;
            $canEditLists = Craft::$app->getUser()->checkPermission('wishlist-manageListType:' . $listType->uid);

            $sources[$key] = [
                'key' => $key,
                'label' => $listType->name,
                'data' => [
                    'id' => $listType->id,
                    'handle' => $listType->handle,
                    'editable' => $canEditLists,
                ],
                'criteria' => ['typeId' => $listType->id, 'editable' => true],
            ];
        }

        return $sources;
    }

    public static function find(): ListQuery
    {
        return new ListQuery(static::class);
    }

    public static function gqlTypeNameByContext(mixed $context): string
    {
        return 'List';
    }

    protected static function defineActions(string $source = null): array
    {
        $actions = [];

        $actions[] = Craft::$app->getElements()->createAction([
            'type' => Delete::class,
            'confirmationMessage' => Craft::t('wishlist', 'Are you sure you want to delete the selected lists?'),
            'successMessage' => Craft::t('wishlist', 'Lists deleted.'),
        ]);

        return $actions;
    }

    protected static function defineTableAttributes(): array
    {
        return [
            'title' => ['label' => Craft::t('app', 'Title')],
            'type' => ['label' => Craft::t('wishlist', 'List Type')],
            'owner' => ['label' => Craft::t('wishlist', 'Owner')],
            'items' => ['label' => Craft::t('wishlist', 'Items')],
            'reference' => ['label' => Craft::t('wishlist', 'Reference')],
            'dateCreated' => ['label' => Craft::t('app', 'Date Created')],
            'dateUpdated' => ['label' => Craft::t('app', 'Date Updated')],
        ];
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        $attributes = [];

        if ($source === '*') {
            $attributes[] = 'type';
        }

        return $attributes;
    }

    protected static function defineSearchableAttributes(): array
    {
        return ['title'];
    }

    protected static function defineSortOptions(): array
    {
        return [
            'title' => Craft::t('app', 'Title'),
            [
                'label' => Craft::t('app', 'Date Created'),
                'orderBy' => 'elements.dateCreated',
                'attribute' => 'dateCreated',
            ],
            [
                'label' => Craft::t('app', 'Date Updated'),
                'orderBy' => 'elements.dateUpdated',
                'attribute' => 'dateUpdated',
            ],
        ];
    }

    public static function eagerLoadingMap(array $sourceElements, string $handle): array|null|false
    {
        if ($handle == 'items') {
            $sourceElementIds = ArrayHelper::getColumn($sourceElements, 'id');

            // Craft clears the item query's order when eager-loading and follows the order of this map instead, so use the
            // same order as `ItemQuery::$defaultOrderBy`.
            $map = (new Query())
                ->select('listId as source, id as target')
                ->from(['{{%wishlist_items}}'])
                ->where(['listId' => $sourceElementIds])
                ->orderBy(['dateCreated' => SORT_DESC, 'id' => SORT_ASC])
                ->all();

            return [
                'elementType' => Item::class,
                'map' => $map,
            ];
        }

        if ($handle == 'owner') {
            $map = [];

            foreach ($sourceElements as $sourceElement) {
                if ($sourceElement->userId) {
                    $map[] = ['source' => $sourceElement->id, 'target' => $sourceElement->userId];
                }
            }

            return [
                'elementType' => User::class,
                'map' => $map,
                'criteria' => ['status' => null],
            ];
        }

        return parent::eagerLoadingMap($sourceElements, $handle);
    }

    protected static function prepElementQueryForTableAttribute(ElementQueryInterface $elementQuery, string $attribute): void
    {
        if ($attribute == 'owner') {
            $elementQuery->andWith('owner');
        } elseif ($attribute == 'items') {
            $elementQuery->andWith(['items', ['count' => true]]);
        } else {
            parent::prepElementQueryForTableAttribute($elementQuery, $attribute);
        }
    }


    // Properties
    // =========================================================================

    public ?string $reference = null;
    public ?string $lastIp = null;
    public ?int $typeId = null;
    public ?int $userId = null;
    public ?string $sessionId = null;
    public ?bool $default = null;

    private ?ListType $_listType = null;
    private ?User $_owner = null;
    private ?User $_user = null;
    private ?FieldLayout $_fieldLayout = null;
    private ?array $_items = null;
    private ?int $_eagerLoadedUserId = null;
    private ?User $_eagerLoadedUser = null;


    // Public Methods
    // =========================================================================

    public function __toString(): string
    {
        return (string)$this->title;
    }

    public function fields(): array
    {
        $fields = parent::fields();

        // The session ID is a guest ownership credential, not public element data.
        unset($fields['sessionId']);

        return $fields;
    }

    public function getName(): ?string
    {
        return $this->title;
    }

    public function canView(User $user): bool
    {
        return $this->_canManage($user);
    }

    public function canSave(User $user): bool
    {
        return $this->_canManage($user);
    }

    public function canDuplicate(User $user): bool
    {
        return $this->_canManage($user);
    }

    public function canDelete(User $user): bool
    {
        return $this->_canManage($user);
    }

    public function canCreateDrafts(User $user): bool
    {
        return true;
    }

    public function isEmpty(): bool
    {
        return count($this->getItems()) ? false : true;
    }

    public function getIsEditable(): bool
    {
        if ($type = $this->getType()) {
            return Craft::$app->getUser()->checkPermission('wishlist-manageListType:' . $type->uid);
        }

        return false;
    }

    public function getFieldLayout(): ?FieldLayout
    {
        if ($this->_fieldLayout) {
            return $this->_fieldLayout;
        }

        $listType = $this->getType();

        if (!$listType) {
            return null;
        }

        return $this->_fieldLayout = $listType->getListFieldLayout();
    }

    public function getType(): ListType
    {
        if ($this->_listType) {
            return $this->_listType;
        }

        $listTypeService = Wishlist::$plugin->getListTypes();

        if ($this->typeId && $listType = $listTypeService->getListTypeById($this->typeId)) {
            return $this->_listType = $listType;
        }

        return $this->_listType = $listTypeService->getDefaultListType();
    }

    public function setType(ListType $listType): void
    {
        $this->_listType = $listType;
        $this->typeId = $listType->id;
    }

    public function setEagerLoadedElements(string $handle, array $elements, EagerLoadPlan $plan): void
    {
        if ($handle == 'items') {
            $this->setItems($elements);
        } elseif ($handle == 'owner') {
            // Keep the user ID as well, so a deleted user isn't looked up again, and a list given another owner doesn't
            // keep this one
            $this->_eagerLoadedUserId = $this->userId;
            $this->_eagerLoadedUser = $elements[0] ?? null;
        } else {
            parent::setEagerLoadedElements($handle, $elements, $plan);
        }
    }

    public function getItems(): array
    {
        // An empty array means the list has no items, so don't query for them again
        if ($this->_items !== null) {
            return $this->_items;
        }

        if ($this->id) {
            // Drafts don't have their own items, so use the items of the list the draft belongs to
            return $this->_items = Item::find()->listId($this->getCanonicalId())->all();
        }

        return [];
    }

    public function setItems(array $items): void
    {
        $this->_items = $items;
    }

    public function getItem(ElementInterface $element, array $params = []): ?Item
    {
        if ($this->id) {
            // For anyone not using query params, ensure we use the eager-loaded items for performance
            if (!$params) {
                return ArrayHelper::firstWhere($this->getItems(), function(Item $item) use ($element) {
                    return $item->elementId === $element->id && $item->elementSiteId === $element->siteId;
                });
            }

            // TODO: change `$params` from a query param to filtering a Collection. This drastically effects performance
            // doing an element query on a list in a loop for example.
            $query = Item::find()
                ->listId($this->getCanonicalId())
                ->elementId($element->id)
                ->elementSiteId($element->siteId);

            Craft::configure($query, $params);

            return $query->one();
        }

        return null;
    }

    public function getHasItem(Item $item): bool
    {
        return $item->getInList($this);
    }

    public function getUser(): ?User
    {
        if ($this->_user !== null) {
            return $this->_user;
        }

        if ($this->userId === null) {
            return null;
        }

        if ($this->_eagerLoadedUserId === $this->userId) {
            return $this->_user = $this->_eagerLoadedUser;
        }

        return $this->_user = User::find()
            ->status(null)
            ->id($this->userId)
            ->one();
    }

    public function getOwnerId(): int|string|null
    {
        return $this->userId ?? $this->sessionId ?? null;
    }

    public function getOwner(): ?User
    {
        if ($this->_owner !== null) {
            return $this->_owner;
        }

        if ($this->userId === null) {
            return null;
        }

        return $this->_owner = $this->getUser();
    }

    public function getAddItemUrl(ElementInterface $element, array $params = []): string
    {
        $params = array_merge(['listType' => $this->getType()->handle], $params);

        return UrlHelper::addUrl($element, $params);
    }

    public function getToggleItemUrl(ElementInterface $element, array $params = []): string
    {
        $params = array_merge(['listType' => $this->getType()->handle], $params);

        return UrlHelper::toggleUrl($element, $params);
    }

    public function getRemoveItemUrl(ElementInterface $element, array $params = []): string
    {
        $params = array_merge(['listType' => $this->getType()->handle], $params);

        return UrlHelper::removeUrl($element, $params);
    }

    public function getPdfUrl(): string
    {
        $currentSite = Craft::$app->getSites()->getCurrentSite();

        return UrlHelper::actionUrl('wishlist/pdf', [
            'listId' => $this->id,
            'reference' => $this->reference,
            'site' => $currentSite->handle,
        ]);
    }

    public function getGqlTypeName(): string
    {
        return static::gqlTypeNameByContext($this);
    }

    public function getAddToCartUrl(): string
    {
        return UrlHelper::actionUrl('wishlist/lists/add-to-cart', ['listId' => $this->id]);
    }

    public function beforeSave(bool $isNew): bool
    {
        // Drafts are created by duplicating the list, but they must keep the list's reference so applying one
        // doesn't break existing share links. Only a real "Save as a new list" gets new values.
        if ($this->duplicateOf && $isNew && !$this->getIsDerivative()) {
            // Ensure when duplicating to reset some values
            $this->reference = Wishlist::$plugin->getLists()->generateReferenceNumber();
            $this->lastIp = null;
        }

        return parent::beforeSave($isNew);
    }

    public function afterSave(bool $isNew): void
    {
        if (!$isNew) {
            $listRecord = ListRecord::findOne($this->id);

            if (!$listRecord) {
                throw new Exception('Invalid list id: ' . $this->id);
            }
        } else {
            $listRecord = new ListRecord();
            $listRecord->id = $this->id;
        }

        $listRecord->typeId = $this->typeId;
        $listRecord->reference = $this->reference;
        $listRecord->lastIp = $this->lastIp;
        $listRecord->userId = $this->userId;
        $listRecord->sessionId = $this->sessionId;
        $listRecord->default = $this->default;

        // Record which attributes changed, so Craft can merge them into the list's drafts. Applying a draft would
        // otherwise put back the values from when it was created.
        $dirtyAttributes = array_keys($listRecord->getDirtyAttributes([
            'typeId',
            'reference',
            'lastIp',
            'userId',
            'sessionId',
            'default',
        ]));

        $listRecord->save(false);

        $this->setDirtyAttributes($dirtyAttributes);

        $this->id = $listRecord->id;

        // Permission checks need to use the list as it's now stored
        Wishlist::$plugin->getLists()->clearStoredLists();
        Wishlist::$plugin->getLists()->clearSavedElements();

        $elementsService = Craft::$app->getElements();

        // If duplicating a list, then duplicate the items. Drafts don't get copies, as those would be live items that
        // show up in item queries.
        if ($this->duplicateOf && $isNew && !$this->getIsDerivative()) {
            foreach ($this->duplicateOf->getItems() as $item) {
                $elementsService->duplicateElement($item, ['listId' => $this->id]);
            }
        }

        parent::afterSave($isNew);

        // A new title, status or custom field value doesn't change the list's own record, so mark the list as active for
        // guest-retention decisions, as item changes do. Bulk resaves aren't activity.
        if (!$isNew && !$this->resaving) {
            Wishlist::$plugin->getLists()->touchList($this->id);
        }

        Wishlist::$plugin->getPdf()->invalidateListCache($this->id);
    }

    public function afterDelete(): void
    {
        Wishlist::$plugin->getLists()->clearStoredLists();
        Wishlist::$plugin->getLists()->clearSavedElements();

        parent::afterDelete();
    }

    public function afterRestore(): void
    {
        Wishlist::$plugin->getLists()->clearStoredLists();
        Wishlist::$plugin->getLists()->clearSavedElements();

        parent::afterRestore();
    }


    // Protected Methods
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();

        $rules[] = [['typeId'], 'required'];

        return $rules;
    }

    protected function attributeHtml(string $attribute): string
    {
        if ($attribute == 'owner') {
            $owner = $this->getOwner();

            if ($owner) {
                return Cp::elementChipHtml($owner);
            }

            // A list keeps its owner's ID when the user is deleted, so it isn't a guest's list
            return $this->userId ? Craft::t('wishlist', 'Deleted user') : Craft::t('wishlist', 'Guest');
        } elseif ($attribute == 'type') {
            if ($listType = $this->getType()) {
                return Craft::t('site', $listType->name);
            }

            return '';
        } elseif ($attribute == 'items') {
            // Drafts don't have their own items, so the index's count doesn't include the list's
            $count = $this->getIsDerivative() ? null : $this->getEagerLoadedElementCount('items');

            return $count ?? count($this->getItems());
        }

        return parent::attributeHtml($attribute);
    }

    protected function cpEditUrl(): ?string
    {
        if ($listType = $this->getType()) {
            return UrlHelper::cpUrl('wishlist/lists/' . $listType->handle . '/' . $this->getCanonicalId());
        }

        return null;
    }

    private function _canManage(User $user): bool
    {
        $typeIds = [$this->typeId];

        if ($this->id) {
            $storedTypeId = Wishlist::$plugin->getLists()->getStoredTypeId($this->id);

            if (!$storedTypeId) {
                return false;
            }

            $typeIds[] = $storedTypeId;
        }

        foreach (array_unique($typeIds) as $typeId) {
            if (!$typeId) {
                return false;
            }

            $type = Wishlist::$plugin->getListTypes()->getListTypeById($typeId);

            if (!$type || !$user->can('wishlist-manageListType:' . $type->uid)) {
                return false;
            }
        }

        return true;
    }
}
