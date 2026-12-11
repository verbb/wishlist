<?php
namespace verbb\wishlist\widgets;

use verbb\wishlist\Wishlist;
use verbb\wishlist\helpers\WidgetHelper;

use Craft;
use craft\base\Widget;

class Usage extends Widget
{
    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('wishlist', '{pluginName} Usage', ['pluginName' => Wishlist::$plugin->getPluginName()]);
    }

    public static function isSelectable(): bool
    {
        return (bool)Wishlist::$plugin->getListTypes()->getEditableListTypeIds();
    }

    public static function icon(): ?string
    {
        return 'chart-simple';
    }


    // Properties
    // =========================================================================

    public ?int $listTypeId = null;


    // Public Methods
    // =========================================================================

    public function getTitle(): ?string
    {
        if ($this->listTypeId && $listType = Wishlist::$plugin->getListTypes()->getListTypeById($this->listTypeId)) {
            return sprintf('%s – %s', parent::getTitle(), Craft::t('site', $listType->name));
        }

        return parent::getTitle();
    }

    public function getBodyHtml(): ?string
    {
        $listTypeIds = WidgetHelper::getListTypeIds($this->listTypeId);

        if (!$listTypeIds) {
            return null;
        }

        return Craft::$app->getView()->renderTemplate('wishlist/_widgets/usage/body', [
            'summary' => Wishlist::$plugin->getStats()->getSummary(['listTypeId' => $listTypeIds]),
        ]);
    }

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('wishlist/_widgets/usage/settings', [
            'widget' => $this,
            'listTypeOptions' => WidgetHelper::getListTypeOptions(),
        ]);
    }
}
