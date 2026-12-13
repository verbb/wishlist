<?php
namespace verbb\wishlist\helpers;

use verbb\wishlist\Wishlist;

use Craft;

/**
 * Shared option lists and permission scoping for the dashboard widgets.
 */
class WidgetHelper
{
    // Static Methods
    // =========================================================================

    /**
     * Returns the list type IDs a widget may report on for the current user.
     *
     * A widget's saved list type is ignored once the user can no longer manage it, so a shared or stale setting never
     * widens what they see. An empty result means the widget has nothing to show.
     */
    public static function getListTypeIds(?int $listTypeId): array
    {
        $editableIds = Wishlist::$plugin->getListTypes()->getEditableListTypeIds();

        if ($listTypeId) {
            return in_array($listTypeId, $editableIds, false) ? [$listTypeId] : [];
        }

        return $editableIds;
    }

    public static function getListTypeOptions(): array
    {
        $options = [['label' => Craft::t('wishlist', 'All list types'), 'value' => '']];

        foreach (Wishlist::$plugin->getListTypes()->getEditableListTypes() as $listType) {
            $options[] = ['label' => Craft::t('site', $listType->name), 'value' => $listType->id];
        }

        return $options;
    }

    /**
     * Returns whether an element type can be used. A disabled plugin's classes can still autoload, so this checks the
     * registered element types.
     */
    public static function isAvailableElementType(?string $elementType): bool
    {
        return $elementType && in_array($elementType, Craft::$app->getElements()->getAllElementTypes(), true);
    }

    /**
     * Returns the element types that have been saved to a list, plus the selected one so it stays selectable.
     */
    public static function getElementTypeOptions(?string $selected = null): array
    {
        $elementTypes = Wishlist::$plugin->getStats()->getSavedElementTypes();

        if (self::isAvailableElementType($selected) && !in_array($selected, $elementTypes, true)) {
            $elementTypes[] = $selected;
        }

        $options = [];

        foreach ($elementTypes as $elementType) {
            $options[] = ['label' => $elementType::pluralDisplayName(), 'value' => $elementType];
        }

        usort($options, fn(array $a, array $b) => strcasecmp($a['label'], $b['label']));

        array_unshift($options, ['label' => Craft::t('wishlist', 'All element types'), 'value' => '']);

        return $options;
    }

    public static function getSiteOptions(): array
    {
        $options = [['label' => Craft::t('wishlist', 'All sites'), 'value' => '']];

        foreach (Craft::$app->getSites()->getAllSites() as $site) {
            $options[] = ['label' => Craft::t('site', $site->getName()), 'value' => $site->id];
        }

        return $options;
    }
}
