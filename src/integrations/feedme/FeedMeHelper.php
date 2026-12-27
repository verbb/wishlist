<?php
namespace verbb\wishlist\integrations\feedme;

use Craft;
use craft\elements\User;
use craft\helpers\Db;

use Cake\Utility\Hash;
use craft\feedme\helpers\DataHelper;

/**
 * Shared lookups for the Wishlist List and Wishlist Item Feed Me element types.
 */
class FeedMeHelper
{
    // Static Methods
    // =========================================================================

    public static function getListTypeId($settings, string $elementClass): ?int
    {
        $listTypeId = $settings['elementGroup'][$elementClass] ?? null;

        return $listTypeId ? (int)$listTypeId : null;
    }

    public static function getSiteId($settings): int
    {
        return (int)(Hash::get($settings, 'siteId') ?: Craft::$app->getSites()->getPrimarySite()->id);
    }

    /**
     * Resolves a mapped user value to a user ID, using the field's match option. When the feed value
     * doesn't match a user, the user chosen as the field's default is used instead.
     */
    public static function findUserId($feedData, $fieldInfo): ?int
    {
        $value = DataHelper::fetchSimpleValue($feedData, $fieldInfo);

        // An element select default arrives as an array of user IDs rather than a value to match
        if (is_array($value)) {
            return self::_getDefaultUserId($fieldInfo);
        }

        if ($value === null || $value === '') {
            return null;
        }

        $user = self::findUser((string)$value, Hash::get($fieldInfo, 'options.match') ?: 'email');

        return $user->id ?? self::_getDefaultUserId($fieldInfo);
    }

    public static function findUser(string $value, string $match): ?User
    {
        $query = User::find()->status(null);

        if ($match === 'id') {
            if (!is_numeric($value)) {
                return null;
            }

            return $query->id((int)$value)->one();
        }

        // Feed values are matched literally, so characters like `*` or `,` aren't read as query syntax
        $value = self::escapeParam($value);

        if (in_array($match, ['email', 'username', 'fullName'], true)) {
            return $query->$match($value)->one();
        }

        // Anything else is a custom field handle on the user field layout
        if (!Craft::$app->getFields()->getLayoutByType(User::class)->getFieldByHandle($match)) {
            return null;
        }

        return $query->$match($value)->one();
    }

    /**
     * Escapes a feed value for a query param that uses `Db::parseParam()`, so it only matches that exact value.
     */
    public static function escapeParam(string $value): string
    {
        $value = Db::escapeParam($value);

        // Craft still reads `and`, `or` or `not` as an operator when it's the first word, such as in “And Then There
        // Were None”, and drops it from the value. An explicit `=` in front stops that.
        return preg_match('/^(?:and|or|not)(?: |$)/i', $value) ? "=$value" : $value;
    }


    // Private Methods
    // =========================================================================

    private static function _getDefaultUserId($fieldInfo): ?int
    {
        $default = Hash::get($fieldInfo, 'default');

        if (is_array($default)) {
            $default = reset($default);
        }

        return $default ? (int)$default : null;
    }
}
