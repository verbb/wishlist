<?php
namespace verbb\wishlist\integrations\feedme;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\ListElement;

use Craft;
use craft\base\ElementInterface;

use DateTime;
use Exception;

use Cake\Utility\Hash;
use craft\feedme\base\Element;
use craft\feedme\helpers\BaseHelper;
use craft\feedme\Plugin as FeedMe;

/**
 * Imports Wishlist lists with Feed Me. Each feed targets one list type, chosen as the feed's element group.
 */
class WishlistList extends Element
{
    // Properties
    // =========================================================================

    public static string $name = 'Wishlist List';
    public static string $class = ListElement::class;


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
        return 'wishlist/_integrations/feedme/list-map';
    }

    public function getGroups(): array
    {
        if (Wishlist::$plugin) {
            return Wishlist::$plugin->getListTypes()->getAllListTypes();
        }

        return [];
    }

    public function parseAttribute($feedData, $fieldHandle, $fieldInfo): mixed
    {
        $value = parent::parseAttribute($feedData, $fieldHandle, $fieldInfo);

        // Keep the title the list already has when the feed doesn't provide one, the same as its reference. For a new
        // list, that's the list type's name. Feed Me skips null, but `parseTitle()` can only return a string.
        if ($fieldHandle === 'title' && $value === '') {
            return null;
        }

        return $value;
    }

    public function getQuery($settings, array $params = []): mixed
    {
        $query = ListElement::find()
            ->status(null)
            ->typeId(FeedMeHelper::getListTypeId($settings, ListElement::class))
            ->siteId(FeedMeHelper::getSiteId($settings));

        Craft::configure($query, $params);

        return $query;
    }

    public function setModel($settings): ElementInterface
    {
        $listTypeId = FeedMeHelper::getListTypeId($settings, ListElement::class);
        $listType = $listTypeId ? Wishlist::$plugin->getListTypes()->getListTypeById($listTypeId) : null;

        // Match what a list created on the front end starts with, so lists imported without a
        // title or reference still behave like any other list. Mapped values replace these.
        // Lists aren't localized, so they stay in the primary site, whatever the feed's Target Site is.
        $this->element = new ListElement();
        $this->element->typeId = $listTypeId;
        $this->element->title = $listType?->name;
        $this->element->reference = Wishlist::$plugin->getLists()->generateReferenceNumber();

        return $this->element;
    }

    public function save($element, $settings): bool
    {
        if (!parent::save($element, $settings)) {
            return false;
        }

        // A list without an owner is purged like a guest's, which is easy to miss when the import reports success
        if (!$element->userId) {
            FeedMe::error('List `#{id}` was saved without an owner. Wishlist treats it as a guest’s list, so it can be deleted with its items. Give it an owner to keep it.', ['id' => $element->id]);
        }

        return true;
    }


    // Protected Methods
    // =========================================================================

    protected function parseTitle($feedData, $fieldInfo): string
    {
        // Feed Me's own method causes an error for a row that has no title at all
        if ($this->fetchSimpleValue($feedData, $fieldInfo) === null) {
            // Without a title to match on, the row could update another of its owner's lists
            if (!empty($this->feed->fieldUnique['title'])) {
                throw new Exception('The list has no title to match on. Add one to the feed, or choose a different unique identifier.');
            }

            return '';
        }

        return parent::parseTitle($feedData, $fieldInfo);
    }

    protected function parseReference($feedData, $fieldInfo): ?string
    {
        $value = $this->fetchSimpleValue($feedData, $fieldInfo);

        // Keep the generated reference when the feed doesn't provide one
        if ($value === null || $value === '') {
            return null;
        }

        return (string)$value;
    }

    protected function parseUserId($feedData, $fieldInfo): ?int
    {
        return FeedMeHelper::findUserId($feedData, $fieldInfo);
    }

    protected function parseDefault($feedData, $fieldInfo): ?bool
    {
        $value = $this->fetchSimpleValue($feedData, $fieldInfo);

        if ($value === null || $value === '') {
            return null;
        }

        return BaseHelper::parseBoolean($value);
    }

    protected function parseDateCreated($feedData, $fieldInfo): ?DateTime
    {
        $value = $this->fetchSimpleValue($feedData, $fieldInfo);

        if ($value === null || $value === '') {
            return null;
        }

        return $this->parseDateAttribute($value, Hash::get($fieldInfo, 'options.match'));
    }
}
