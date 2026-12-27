<?php
namespace verbb\wishlist\migrations;

use craft\db\Migration;
use craft\db\Query;
use craft\db\Table;

class m261226_000000_restore_shortlist_titles extends Migration
{
    // Public Methods
    // =========================================================================

    public function safeUp(): bool
    {
        // Only sites that have used Shortlist have this table
        if (!$this->db->tableExists('{{%shortlist_list}}')) {
            return true;
        }

        // Lists migrated from Shortlist on Craft 5 were left without a title, so they couldn't be opened or saved
        $listTypeNames = (new Query())
            ->select(['lists.id', 'listtypes.name'])
            ->from(['lists' => '{{%wishlist_lists}}'])
            ->innerJoin(['shortlists' => '{{%shortlist_list}}'], '[[shortlists.id]] = [[lists.id]]')
            ->innerJoin(['listtypes' => '{{%wishlist_listtypes}}'], '[[listtypes.id]] = [[lists.typeId]]')
            ->innerJoin(['elements_sites' => Table::ELEMENTS_SITES], '[[elements_sites.elementId]] = [[lists.id]]')
            ->where(['elements_sites.title' => [null, '']])
            ->pairs();

        // Their titles are still in the old content table, unless it was removed after the upgrade
        $hasOldTitles = $this->db->columnExists('{{%content}}', 'elementId') && $this->db->columnExists('{{%content}}', 'title');

        foreach ($listTypeNames as $listId => $listTypeName) {
            $titles = [];

            if ($hasOldTitles) {
                $titles = (new Query())
                    ->select(['title'])
                    ->from('{{%content}}')
                    ->where(['elementId' => $listId])
                    ->andWhere(['not', ['title' => [null, '']]])
                    ->column();
            }

            $this->update(Table::ELEMENTS_SITES, ['title' => $titles[0] ?? $listTypeName], ['elementId' => $listId, 'title' => [null, '']]);
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261226_000000_restore_shortlist_titles cannot be reverted.\n";

        return false;
    }
}
