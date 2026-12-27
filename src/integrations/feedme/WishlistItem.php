<?php
namespace verbb\wishlist\integrations\feedme;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\Item;
use verbb\wishlist\elements\ListElement;

use Craft;
use craft\base\ElementInterface;
use craft\helpers\Db;
use craft\helpers\Json;

use yii\base\UnknownMethodException;
use yii\base\UnknownPropertyException;

use DateTime;
use Exception;

use Cake\Utility\Hash;
use craft\feedme\Plugin as FeedMe;
use craft\feedme\base\Element;

/**
 * Imports Wishlist items with Feed Me. Each feed targets one list type, and every row is added to a
 * list of that type, found by its ID, reference, title or owner.
 */
class WishlistItem extends Element
{
    // Constants
    // =========================================================================

    private const OWNER_MATCHES = ['ownerEmail' => 'email', 'ownerUsername' => 'username', 'ownerId' => 'id'];


    // Properties
    // =========================================================================

    public static string $name = 'Wishlist Item';
    public static string $class = Item::class;


    // Public Methods
    // =========================================================================

    public function getGroupsTemplate(): string
    {
        return 'wishlist/_integrations/feedme/groups';
    }

    public function getColumnTemplate(): string
    {
        return 'wishlist/_integrations/feedme/column';
    }

    public function getMappingTemplate(): string
    {
        return 'wishlist/_integrations/feedme/item-map';
    }

    public function getGroups(): array
    {
        if (Wishlist::$plugin) {
            return Wishlist::$plugin->getListTypes()->getAllListTypes();
        }

        return [];
    }

    public function getElementTypeOptions(): array
    {
        $options = [];

        foreach (Wishlist::$plugin->getItems()->getSupportedElementTypes() as $elementType) {
            /* @var ElementInterface $elementType */
            $options[] = ['label' => $elementType::displayName(), 'value' => $elementType];
        }

        return $options;
    }

    public function getQuery($settings, array $params = []): mixed
    {
        $query = Item::find()
            ->status(null)
            ->listTypeId(FeedMeHelper::getListTypeId($settings, Item::class))
            ->siteId(FeedMeHelper::getSiteId($settings));

        Craft::configure($query, $params);

        return $query;
    }

    public function setModel($settings): ElementInterface
    {
        // Items aren't localized, so they can only be saved in the primary site, which is the default for a new element.
        // The feed's Target Site is where linked elements are found, and it's stored on the item as `elementSiteId`.
        $this->element = new Item();

        // An item gets its field layout from its list, which isn't known yet when Feed Me parses the custom fields
        // chosen as unique identifiers. Every list in the feed is of this type, so the layout is the same.
        $this->element->setListTypeId(FeedMeHelper::getListTypeId($settings, Item::class));

        return $this->element;
    }

    public function matchExistingElement($data, $settings): mixed
    {
        // When the list or element chosen as an identifier has no value, matching on the remaining
        // identifiers would update the same element's item in another list, so treat the row as new.
        // Saving it then reports what's missing.
        foreach (['listId', 'elementId'] as $handle) {
            if (!empty($settings['fieldUnique'][$handle]) && ($data[$handle] ?? null) === null) {
                return null;
            }
        }

        // The same element can be in a list more than once with different options. When Options is an identifier, match
        // by signature as adding an item on the front end does, so a row without options matches the item without any.
        if (!empty($settings['fieldUnique']['options']) && isset($settings['fieldMapping']['options'])) {
            // Most items have no options, so without a list and an element this would match other people's items
            if (!isset($data['listId'], $data['elementId'])) {
                throw new Exception('Options can only be a unique identifier along with List and Element. Choose those as well.');
            }

            $options = $data['options'] ?? [];
            $data['options'] = is_array($options) ? Wishlist::$plugin->getItems()->getOptionsSignature($options) : $options;
        }

        return parent::matchExistingElement($data, $settings);
    }

    public function save($element, $settings): bool
    {
        // Report the row rather than failing on the database constraint
        if (!$element->listId) {
            throw new Exception('The item has no list. Map the List field to a value or default.');
        }

        if (!$element->elementId) {
            throw new Exception('The item has no element. Check the Element mapping and its element type.');
        }

        return parent::save($element, $settings);
    }


    // Protected Methods
    // =========================================================================

    protected function parseListId($feedData, $fieldInfo): ?int
    {
        $value = $this->fetchSimpleValue($feedData, $fieldInfo);
        $match = Hash::get($fieldInfo, 'options.match') ?: 'id';
        $listTypeId = FeedMeHelper::getListTypeId($this->feed, Item::class);

        if ($value === null || $value === '' || !$listTypeId) {
            return null;
        }

        $value = (string)$value;

        // Matching by owner finds that user's list of this type, so a feed of items can rebuild
        // each user's wishlist without importing the lists first.
        if (isset(self::OWNER_MATCHES[$match])) {
            return $this->_getOwnerListId($value, self::OWNER_MATCHES[$match], $listTypeId, (bool)Hash::get($fieldInfo, 'options.create'));
        }

        $query = ListElement::find()
            ->status(null)
            ->typeId($listTypeId);

        if ($match === 'id' && is_numeric($value)) {
            $query->id((int)$value);
        } elseif ($match === 'reference') {
            $query->reference(Db::escapeParam($value));
        } elseif ($match === 'title') {
            $query->title(FeedMeHelper::escapeParam($value));
        } else {
            $query = null;
        }

        $list = $query?->one();

        // Stop the row here, before Feed Me parses custom fields that depend on the list's type
        if (!$list) {
            throw new Exception(sprintf('No list of this type found where `%s` is `%s`.', $match, $value));
        }

        return $list->id;
    }

    protected function parseElementId($feedData, $fieldInfo): ?int
    {
        $value = $this->fetchSimpleValue($feedData, $fieldInfo);
        $elementType = Hash::get($fieldInfo, 'options.elementType');
        $match = Hash::get($fieldInfo, 'options.match') ?: 'id';

        if ($value === null || $value === '') {
            return null;
        }

        // Only link element types Wishlist supports, the same as adding an item from the control panel
        if (!$elementType || !in_array($elementType, Wishlist::$plugin->getItems()->getSupportedElementTypes(), true)) {
            throw new Exception(sprintf('`%s` is not a supported element type.', $elementType));
        }

        $element = $this->_findElement((string)$value, $elementType, $match);

        if (!$element) {
            throw new Exception(sprintf('No %s found where `%s` is `%s`.', $elementType::lowerDisplayName(), $match, $value));
        }

        // The element's class and site are stored alongside its ID, so set them with the ID
        $this->element->elementClass = $element::class;
        $this->element->elementSiteId = $element->siteId;

        return $element->id;
    }

    protected function parseOptions($feedData, $fieldInfo): ?array
    {
        $value = $this->fetchSimpleValue($feedData, $fieldInfo);

        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $value = Json::decodeIfJson($value);
        }

        if (!is_array($value)) {
            throw new Exception('Item options must be a JSON object.');
        }

        // Options aren't a public property, so Feed Me can't apply them as an attribute
        $this->element->setOptions($value);

        return $value;
    }

    protected function parseDateCreated($feedData, $fieldInfo): ?DateTime
    {
        $value = $this->fetchSimpleValue($feedData, $fieldInfo);

        if ($value === null || $value === '') {
            return null;
        }

        return $this->parseDateAttribute($value, Hash::get($fieldInfo, 'options.match'));
    }


    // Private Methods
    // =========================================================================

    private function _findElement(string $value, string $elementType, string $match): ?ElementInterface
    {
        /* @var ElementInterface $elementType */
        $query = $elementType::find()
            ->status(null)
            ->siteId(FeedMeHelper::getSiteId($this->feed));

        if ($match === 'id') {
            if (!is_numeric($value)) {
                return null;
            }

            return $query->id((int)$value)->one();
        }

        // Any other match is a query param, such as `slug`, a Commerce `sku`, or a custom field handle
        try {
            Craft::configure($query, [$match => FeedMeHelper::escapeParam($value)]);
        } catch (UnknownPropertyException|UnknownMethodException) {
            throw new Exception(sprintf('%s elements can’t be matched by `%s`.', $elementType::displayName(), $match));
        }

        return $query->one();
    }

    private function _getOwnerListId(string $value, string $userMatch, int $listTypeId, bool $create): int
    {
        $user = FeedMeHelper::findUser($value, $userMatch);

        if (!$user) {
            throw new Exception(sprintf('No user found where `%s` is `%s`.', $userMatch, $value));
        }

        $query = ListElement::find()
            ->status(null)
            ->typeId($listTypeId)
            ->userId($user->id);

        // Prefer the owner's default list, then their oldest list of this type
        $list = (clone $query)->default(true)->one() ?? $query->orderBy(['elements.id' => SORT_ASC])->one();

        if ($list) {
            return $list->id;
        }

        if (!$create) {
            throw new Exception(sprintf('`%s` has no list of this type. Enable creating lists for owners to add one.', $value));
        }

        $listType = Wishlist::$plugin->getListTypes()->getListTypeById($listTypeId);

        // Built here rather than with `createList()`, which assigns the current user, session and IP address
        $list = new ListElement();
        $list->typeId = $listTypeId;
        $list->title = $listType?->name;
        $list->reference = Wishlist::$plugin->getLists()->generateReferenceNumber();
        $list->userId = $user->id;
        $list->default = true;

        if (!Wishlist::$plugin->getLists()->saveElement($list)) {
            throw new Exception(sprintf('Unable to create a list for `%s`: %s', $value, Json::encode($list->getErrors())));
        }

        FeedMe::info('Wishlist list `#{id}` created for `{value}`.', ['id' => $list->id, 'value' => $value]);

        return $list->id;
    }
}
