<?php
namespace verbb\wishlist\migrations;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\Item;
use verbb\wishlist\elements\ListElement;

use Craft;
use craft\db\Migration;
use craft\db\Query;
use craft\helpers\Console;
use craft\helpers\Json;

use yii\helpers\Markdown;

class MigrateUpvote extends Migration
{
    // Properties
    // =========================================================================

    public ?int $id = null;


    // Public Methods
    // =========================================================================

    public function safeUp(): bool
    {
        $history = (new Query())
            ->from('{{%upvote_userhistories}}')
            ->where(['id' => $this->id])
            ->one();

        if (!$history) {
            return false;
        }

        $listType = Wishlist::$plugin->getListTypes()->getDefaultListType();

        // Create a new list
        $list = new ListElement();
        $list->userId = $history['id'];
        $list->reference = Wishlist::$plugin->getLists()->generateReferenceNumber();
        $list->typeId = $listType->id;
        $list->title = $listType->name;

        if (!Wishlist::$plugin->getLists()->saveElement($list)) {
            foreach ($list->getErrors() as $attr => $errors) {
                foreach ($errors as $error) {
                    $this->stdout("    > $attr: $error", Console::FG_RED);
                }
            }

            return false;
        }

        $this->stdout("    > History for user #{$history['id']} migrated.", Console::FG_GREEN);

        // Add all items to the list
        $votes = Json::decode($history['history']);

        // Votes made with a key are stored as `elementId:key`, and one element can have several. Add each element once.
        $elementIds = array_unique(array_map('intval', array_keys($votes)));

        foreach ($elementIds as $elementId) {
            // Upvote doesn't record a site, so try the current site first, then any other site the element is on
            $element = Craft::$app->getElements()->getElementById($elementId) ?? Craft::$app->getElements()->getElementById($elementId, null, '*');

            if (!$element) {
                $this->stdout("    > Unable to find element $elementId", Console::FG_RED);

                continue;
            }

            $item = new Item();
            $item->listId = $list->id;
            $item->elementId = $elementId;
            $item->elementSiteId = $element->siteId;
            $item->elementClass = $element::class;
            $item->options = Json::encode([]);
            $item->optionsSignature = md5(Json::encode([]));

            if (!Wishlist::$plugin->getItems()->saveElement($item)) {
                foreach ($item->getErrors() as $attr => $errors) {
                    foreach ($errors as $error) {
                        $this->stdout("    > $attr: $error", Console::FG_RED);
                    }
                }

                continue;
            }

            $this->stdout("    > Element ID #{$elementId} migrated.", Console::FG_GREEN);
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }


    // Private Methods
    // =========================================================================

    private function stdout($string, $color = ''): void
    {
        $class = '';

        if ($color) {
            $class = 'color-' . $color;
        }

        echo '<div class="log-label ' . $class . '">' . Markdown::processParagraph($string) . '</div>';
    }

}
