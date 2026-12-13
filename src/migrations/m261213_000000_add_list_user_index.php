<?php
namespace verbb\wishlist\migrations;

use craft\db\Migration;
use craft\helpers\Db;

class m261213_000000_add_list_user_index extends Migration
{
    // Public Methods
    // =========================================================================

    public function safeUp(): bool
    {
        // Every lookup of a logged-in user's lists filters by user, which the guest session index can't serve
        if (!Db::findIndex('{{%wishlist_lists}}', ['userId'])) {
            $this->createIndex(null, '{{%wishlist_lists}}', ['userId'], false);
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261213_000000_add_list_user_index cannot be reverted.\n";

        return false;
    }
}
