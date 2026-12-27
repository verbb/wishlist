<?php
namespace verbb\wishlist\integrations\feedme;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\ListElement;

use Craft;
use craft\base\ElementInterface;

use DateTime;

use Cake\Utility\Hash;
use craft\feedme\base\Element;
use craft\feedme\helpers\BaseHelper;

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


    // Protected Methods
    // =========================================================================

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
