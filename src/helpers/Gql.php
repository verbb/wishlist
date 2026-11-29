<?php
namespace verbb\wishlist\helpers;

use verbb\wishlist\elements\Item;

use craft\base\ElementInterface;
use craft\elements\Address;
use craft\elements\User;
use craft\helpers\Gql as GqlHelper;

class Gql extends GqlHelper
{
    // Static Methods
    // =========================================================================

    public static function canQueryWishlist(): bool
    {
        $allowedEntities = self::extractAllowedEntitiesFromSchema();

        return isset($allowedEntities['wishlistListTypes']);
    }

    public static function canQueryWishlistItems(): bool
    {
        $allowedEntities = self::extractAllowedEntitiesFromSchema();

        return isset($allowedEntities['wishlistListTypes']);
    }

    public static function resolveItemElement(Item $item): ?ElementInterface
    {
        $element = $item->getElement();

        // Wishlist access alone doesn't grant access to users or their addresses.
        if (($element instanceof User || $element instanceof Address) && !self::canQueryUsers()) {
            return null;
        }

        return $element;
    }
}
