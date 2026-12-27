<?php
namespace verbb\wishlist\migrations;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\Item as ItemElement;
use verbb\wishlist\elements\ListElement;
use verbb\wishlist\records\ListRecord;
use verbb\wishlist\records\Item;

use craft\db\Migration;
use craft\db\Query;
use craft\db\Table;
use craft\elements\Asset;
use craft\elements\Tag;
use craft\elements\User;
use craft\elements\Category;
use craft\elements\Entry;
use craft\helpers\Json;

use craft\commerce\elements\Variant;
use craft\commerce\elements\Product;

class MigrateShortlist extends Migration
{
    // Properties
    // =========================================================================

    public mixed $shortlistId = null;

    private mixed $_list = null;


    // Public Methods
    // =========================================================================

    public function safeUp(): bool
    {
        if ($this->_list = $this->_migrateList()) {
            $this->_migrateItems();
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }


    // Private Methods
    // =========================================================================

    private function _migrateList(): bool|ListRecord
    {
        $shortlist = (new Query())
            ->from('{{%shortlist_list}}')
            ->where(['id' => $this->shortlistId])
            ->one();

        if (!$shortlist) {
            return false;
        }

        // Rename the element type, easy
        $element = (new Query())
            ->from(Table::ELEMENTS)
            ->where(['id' => $shortlist['id'], 'type' => 'Shortlist_List'])
            ->one();

        if ($element) {
            $this->update(Table::ELEMENTS, ['type' => ListElement::class], ['id' => $shortlist['id']]);
        }

        // Create a new record to link to the element that's been converted
        $list = ListRecord::findOne($shortlist['id']);

        if (!$list) {
            $list = new ListRecord();
        }

        $list->id = $shortlist['id'];
        $list->default = $shortlist['default'];
        $list->typeId = Wishlist::$plugin->getListTypes()->getDefaultListType()->id;

        if ($shortlist['ownerType'] === 'member') {
            $list->userId = $shortlist['ownerId'];
        } else {
            $list->sessionId = $shortlist['ownerId'];
        }

        $shareSlug = $shortlist['shareSlug'] ?? '';

        if ($shareSlug) {
            $list->reference = substr($shareSlug, 0, 10);
        } elseif (!$list->reference) {
            $list->reference = Wishlist::$plugin->getLists()->generateReferenceNumber();
        }

        $list->save(false);

        $this->_migrateListTitle($list);

        return $list;
    }

    private function _migrateListTitle(ListRecord $list): void
    {
        // Leave a title that's already there, as the list may have been renamed since it was first migrated
        $missingTitle = ['elementId' => $list->id, 'title' => [null, '']];

        if (!(new Query())->from(Table::ELEMENTS_SITES)->where($missingTitle)->exists()) {
            return;
        }

        $titles = [];

        // Craft 5 only moves titles out of its old content table for element types it knows, so Shortlist's are still
        // there. The table is dropped once it's empty, and sites that started on Craft 5 never had it.
        if ($this->db->columnExists('{{%content}}', 'elementId') && $this->db->columnExists('{{%content}}', 'title')) {
            $titles = (new Query())
                ->select(['title'])
                ->from('{{%content}}')
                ->where(['elementId' => $list->id])
                ->andWhere(['not', ['title' => [null, '']]])
                ->column();
        }

        // Lists need a title to be saved, so fall back to the list type's name, as new lists do
        $title = $titles[0] ?? Wishlist::$plugin->getListTypes()->getDefaultListType()->name;

        $this->update(Table::ELEMENTS_SITES, ['title' => $title], $missingTitle);
    }

    private function _migrateItems(): void
    {
        $shortlistItems = (new Query())
            ->from('{{%shortlist_item}}')
            ->where(['listId' => $this->_list->id])
            ->all();

        foreach ($shortlistItems as $shortlistItem) {
            // Rename the element type - there's too many cases to cover them all, but try a few...
            $element = (new Query())
                ->from(Table::ELEMENTS)
                ->where(['id' => $shortlistItem['id'], 'type' => 'Shortlist_Item'])
                ->one();

            $elementClass = '';

            if ($shortlistItem['elementType'] === 'Entry') {
                $elementClass = Entry::class;
            } elseif ($shortlistItem['elementType'] === 'Category') {
                $elementClass = Category::class;
            } elseif ($shortlistItem['elementType'] === 'User') {
                $elementClass = User::class;
            } elseif ($shortlistItem['elementType'] === 'Tag') {
                $elementClass = Tag::class;
            } elseif ($shortlistItem['elementType'] === 'Asset') {
                $elementClass = Asset::class;
            } elseif ($shortlistItem['elementType'] === 'Commerce_Product') {
                $elementClass = Product::class;
            } elseif ($shortlistItem['elementType'] === 'Commerce_Variant') {
                $elementClass = Variant::class;
            }

            // The item's own element becomes a Wishlist item, whatever it links to. `$elementClass` is the linked
            // element's class, which only belongs on the item record.
            if ($element) {
                $this->update(Table::ELEMENTS, ['type' => ItemElement::class], ['id' => $shortlistItem['id']]);
            }

            // Create a new record to link to the element that's been converted
            $item = Item::findOne($shortlistItem['id']);

            if (!$item) {
                $item = new Item();
            }

            $item->id = $shortlistItem['id'];
            $item->listId = $shortlistItem['listId'];
            $item->elementId = $shortlistItem['elementId'];

            // Read the site from the table, because loading the element fails when its plugin is disabled
            $item->elementSiteId = (new Query())
                ->select(['elements_sites.siteId'])
                ->from(['elements_sites' => Table::ELEMENTS_SITES])
                ->innerJoin(['sites' => Table::SITES], '[[sites.id]] = [[elements_sites.siteId]]')
                ->where(['elements_sites.elementId' => $shortlistItem['elementId'], 'sites.dateDeleted' => null])
                ->orderBy(['sites.primary' => SORT_DESC, 'sites.sortOrder' => SORT_ASC])
                ->scalar() ?: null;

            // Item queries read the date from this record, so keep it in step with the element, which has the original date
            $item->dateCreated = (new Query())
                ->select(['dateCreated'])
                ->from(Table::ELEMENTS)
                ->where(['id' => $shortlistItem['id']])
                ->scalar() ?: null;

            $item->elementClass = $elementClass;
            $item->options = Json::encode([]);
            $item->optionsSignature = md5(Json::encode([]));

            $item->save(false);
        }
    }

}
