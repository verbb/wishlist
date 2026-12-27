<?php
namespace verbb\wishlist\migrations;

use craft\db\Migration;
use craft\helpers\Db;

class m261226_000000_add_list_reference_index extends Migration
{
    // Public Methods
    // =========================================================================

    public function safeUp(): bool
    {
        // Shared list pages find a list by its reference alone, so the other indexes can't help
        if (!Db::findIndex('{{%wishlist_lists}}', ['reference'])) {
            $this->createIndex(null, '{{%wishlist_lists}}', ['reference'], false);
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261226_000000_add_list_reference_index cannot be reverted.\n";

        return false;
    }
}
