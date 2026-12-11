<?php
namespace verbb\wishlist\migrations;

use craft\db\Migration;
use craft\helpers\Db;

class m261212_000000_add_item_element_indexes extends Migration
{
    // Public Methods
    // =========================================================================

    public function safeUp(): bool
    {
        // Save counts group items by element and count their lists, and the widgets filter by element type
        if (!Db::findIndex('{{%wishlist_items}}', ['elementId', 'listId'])) {
            $this->createIndex(null, '{{%wishlist_items}}', ['elementId', 'listId'], false);
        }

        if (!Db::findIndex('{{%wishlist_items}}', ['elementClass'])) {
            $this->createIndex(null, '{{%wishlist_items}}', ['elementClass'], false);
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261212_000000_add_item_element_indexes cannot be reverted.\n";

        return false;
    }
}
