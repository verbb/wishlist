<?php
namespace verbb\wishlist\console\controllers;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\Item;

use Craft;
use craft\console\Controller;
use craft\db\Query;
use craft\helpers\Console;
use craft\helpers\Db;

use yii\console\ExitCode;
use yii\web\Response;

/**
 * Manages Wishlist Items.
 */
class ItemsController extends Controller
{
    // Public Methods
    // =========================================================================

    /**
     * Removes any items that belong to a list that no longer exists.
     */
    public function actionCleanupOrphanedItems()
    {
        // Allow batch processing for large items/lists. Both loops page by ID rather than by offset, because they
        // delete rows from the set they're paging through, and an offset would skip rows that move into its place.
        $limit = 200;
        $lastId = 0;

        do {
            $itemElements = (new Query())
                ->select(['id'])
                ->from(['{{%elements}}'])
                ->where(['type' => Item::class])
                ->andWhere(['>', 'id', $lastId])
                ->orderBy(['id' => SORT_ASC])
                ->limit($limit)
                ->column();

            foreach ($itemElements as $itemElement) {
                $lastId = $itemElement;

                $item = (new Query())
                    ->from(['{{%wishlist_items}}'])
                    ->where(['id' => $itemElement])
                    ->exists();

                if (!$item) {
                    $this->stderr('Removed item element ' . $itemElement . '.' . PHP_EOL, Console::FG_GREEN);

                    Db::delete('{{%elements}}', ['id' => $itemElement]);
                    Db::delete('{{%searchindex}}', ['elementId' => $itemElement]);
                }
            }
        } while ($itemElements);

        $lastId = 0;

        // Clear any items that no longer reference an element
        do {
            $itemElements = (new Query())
                ->select(['id'])
                ->from(['{{%wishlist_items}}'])
                ->where(['elementId' => null])
                ->andWhere(['>', 'id', $lastId])
                ->orderBy(['id' => SORT_ASC])
                ->limit($limit)
                ->column();

            foreach ($itemElements as $itemElement) {
                $lastId = $itemElement;

                $this->stderr('Removed item element ' . $itemElement . ' due to deleted linked element.' . PHP_EOL, Console::FG_GREEN);

                // Delete the item's element row, which cascades to `wishlist_items`, so it isn't left behind as an
                // orphan. The search index has no foreign key, so clear it as well.
                Db::delete('{{%elements}}', ['id' => $itemElement]);
                Db::delete('{{%searchindex}}', ['elementId' => $itemElement]);
            }
        } while ($itemElements);

        // Craft doesn't know about rows that are deleted directly, so clear its element caches here
        Craft::$app->getElements()->invalidateCachesForElementType(Item::class);

        return ExitCode::OK;
    }
}
