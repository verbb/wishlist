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
        $generalConfig = Craft::$app->getConfig()->getGeneral();
        $currentSite = Craft::$app->getSites()->getCurrentSite();

        // Craft's action URLs start at the web root, so on a site in a sub-folder they can run on another site, which
        // refuses this site's elements. Use the current site's own URL for its elements. The primary site only needs that
        // when it's in another site's folder.
        if (
            $element->siteId === $currentSite->id &&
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
