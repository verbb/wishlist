<?php
namespace verbb\wishlist\helpers;

use verbb\wishlist\elements\Item;
use verbb\wishlist\elements\ListElement;

use Craft;
use craft\base\ElementInterface;
use craft\helpers\Json;
use craft\helpers\UrlHelper as CraftUrlHelper;
use craft\models\Site;

class UrlHelper extends CraftUrlHelper
{
    // Static Methods
    // =========================================================================

    public static function addUrl(ElementInterface $element, array $params = []): string
    {
        $defaultParams = ['elementId' => $element->id, 'elementSiteId' => $element->siteId];
        $params = static::encodeUrlParams($defaultParams, $params);

        return self::_itemActionUrl('wishlist/items/add', $element, ['wl' => $params]);
    }

    public static function toggleUrl(ElementInterface $element, array $params = []): string
    {
        $defaultParams = ['elementId' => $element->id, 'elementSiteId' => $element->siteId];
        $params = static::encodeUrlParams($defaultParams, $params);

        return self::_itemActionUrl('wishlist/items/toggle', $element, ['wl' => $params]);
    }

    public static function removeUrl(ElementInterface $element, array $params = []): string
    {
        $defaultParams = ['elementId' => $element->id, 'elementSiteId' => $element->siteId];
        $params = static::encodeUrlParams($defaultParams, $params);

        return self::_itemActionUrl('wishlist/items/remove', $element, ['wl' => $params]);
    }

    public static function addToCartUrl(ListElement $list): string
    {
        // Commerce uses the cart for the store of the site the action runs on, so that has to be the current site
        return self::_currentSiteActionUrl('wishlist/lists/add-to-cart', ['listId' => $list->id]);
    }

    public static function encodeUrlParams(array $params, array $extraParams): string
    {
        $params = array_merge($params, $extraParams);

        return self::_base64UrlEncode(Json::encode($params));
    }

    public static function decodeUrlParams(string $params): array
    {
        return Json::decode(self::_base64UrlDecode($params));
    }


    // Private Methods
    // =========================================================================

    private static function _itemActionUrl(string $action, ElementInterface $element, array $params): string
    {
        // The site an action runs on refuses other sites' elements, so only use the current site for its own
        if ($element->siteId === Craft::$app->getSites()->getCurrentSite()->id) {
            return self::_currentSiteActionUrl($action, $params);
        }

        return static::actionUrl($action, $params);
    }

    private static function _currentSiteActionUrl(string $action, array $params): string
    {
        $generalConfig = Craft::$app->getConfig()->getGeneral();
        $currentSite = Craft::$app->getSites()->getCurrentSite();

        // Craft's action URLs start at the web root, so on a site in a sub-folder they can run on another site. Use the
        // current site's own URL instead. The primary site only needs that when it's in another site's folder.
        if (
            Craft::$app->getRequest()->getIsSiteRequest() &&
            !$generalConfig->headlessMode &&
            (!$currentSite->primary || self::_isInsideAnotherSite($currentSite))
        ) {
            $url = static::siteUrl($generalConfig->actionTrigger . '/' . $action, $params);

            // As with Craft's action URLs, leave out the token from a preview, which would run instead of the action
            return static::removeParam($url, $generalConfig->tokenParam);
        }

        return static::actionUrl($action, $params);
    }

    private static function _isInsideAnotherSite(Site $currentSite): bool
    {
        $currentUrl = (string)$currentSite->getBaseUrl();

        foreach (Craft::$app->getSites()->getAllSites(false) as $site) {
            $url = $site->getBaseUrl();

            if ($url && $url !== $currentUrl && str_starts_with($currentUrl, $url)) {
                return true;
            }
        }

        return false;
    }

    private static function _base64UrlEncode(string $input): string
    {
        return strtr(base64_encode($input), '+/=', '._-');
    }

    private static function _base64UrlDecode(string $input): string
    {
        return base64_decode(strtr($input, '._-', '+/='));
    }
}
