<?php
namespace verbb\wishlist\services;

use verbb\wishlist\Wishlist;
use verbb\wishlist\helpers\WidgetHelper;

use craft\base\Component;
use craft\base\ElementInterface;
use craft\db\Query;
use craft\db\Table;
use craft\helpers\DateTimeHelper;
use craft\helpers\Db;

use yii\base\InvalidArgumentException;
use yii\db\Expression;

use DateTime;

/**
 * Aggregate usage figures for lists and the elements saved to them.
 *
 * Figures reflect the lists that currently exist. Inactive lists purged by garbage collection, and lists or items
 * in the trash, are not counted. Neither are drafts, which have their own rows for unsaved control panel edits. A
 * "save" is one list containing an element, so an element added to the same list several times with different options
 * still counts once for that list.
 */
class Stats extends Component
{
    // Constants
    // =========================================================================

    public const DEFAULT_LIMIT = 10;


    // Properties
    // =========================================================================

    private ?array $_savedElementTypes = null;


    // Public Methods
    // =========================================================================

    /**
     * Returns overall list and item counts.
     *
     * Supported criteria are `listTypeId`, `listType` (a handle), `elementType`, `siteId` and `since`. The element
     * criteria and `since` only apply to the item counts, because a list doesn't belong to an element type or site.
     */
    public function getSummary(array $criteria = []): array
    {
        $criteria = $this->_normalizeCriteria($criteria);

        $lists = $this->_listQuery($criteria)
            ->select([
                'lists' => new Expression('COUNT(*)'),
                'users' => new Expression('COUNT(DISTINCT [[lists.userId]])'),
                'guestLists' => new Expression('SUM(CASE WHEN [[lists.userId]] IS NULL THEN 1 ELSE 0 END)'),
            ])
            ->one();

        $items = $this->_itemQuery($criteria)
            ->select([
                'items' => new Expression('COUNT(*)'),
                'elements' => new Expression('COUNT(DISTINCT [[items.elementId]])'),
            ])
            ->one();

        return [
            'lists' => (int)($lists['lists'] ?? 0),
            'users' => (int)($lists['users'] ?? 0),
            'guestLists' => (int)($lists['guestLists'] ?? 0),
            'items' => (int)($items['items'] ?? 0),
            'elements' => (int)($items['elements'] ?? 0),
        ];
    }

    /**
     * Returns the elements saved to the most lists, most saved first.
     *
     * Rows are keyed by element ID in ranked order, so templates can pass the keys to an element query with
     * `fixedOrder()` and look up each element's count. Each row has `elementId`, `elementType` and `saves` keys.
     * Elements aren't loaded, so callers apply their own status and site rules when querying them. Supports the same
     * criteria as `getSummary()`, plus `limit`.
     */
    public function getMostSaved(array $criteria = []): array
    {
        $criteria = $this->_normalizeCriteria($criteria);

        $rows = $this->_itemQuery($criteria)
            ->select([
                'elementId' => 'items.elementId',
                'elementType' => 'savedElements.type',
                'saves' => new Expression('COUNT(DISTINCT [[items.listId]])'),
                'lastSaved' => new Expression('MAX([[items.dateCreated]])'),
            ])
            ->groupBy(['items.elementId', 'savedElements.type'])
            // Break ties with the most recently saved element, then the ID so results are stable between requests
            ->orderBy([
                'saves' => SORT_DESC,
                'lastSaved' => SORT_DESC,
                'elementId' => SORT_ASC,
            ])
            ->limit($criteria['limit'] ?? self::DEFAULT_LIMIT)
            ->all();

        $results = [];

        foreach ($rows as $row) {
            $results[(int)$row['elementId']] = [
                'elementId' => (int)$row['elementId'],
                'elementType' => $row['elementType'],
                'saves' => (int)$row['saves'],
            ];
        }

        return $results;
    }

    /**
     * Returns how many lists an element is saved to, across all its sites unless `siteId` is given.
     */
    public function getSaveCount(ElementInterface|int $element, array $criteria = []): int
    {
        $criteria = $this->_normalizeCriteria($criteria);

        // Drafts and revisions are never saved to lists, so count against the canonical element
        $elementId = $element instanceof ElementInterface ? $element->getCanonicalId() : $element;

        if (!$elementId) {
            return 0;
        }

        return (int)$this->_itemQuery($criteria)
            ->andWhere(['items.elementId' => $elementId])
            ->select(new Expression('COUNT(DISTINCT [[items.listId]])'))
            ->scalar();
    }

    /**
     * Returns the element types that have been saved to at least one list.
     */
    public function getSavedElementTypes(): array
    {
        if ($this->_savedElementTypes !== null) {
            return $this->_savedElementTypes;
        }

        $elementTypes = (new Query())
            ->select(['elementClass'])
            ->distinct()
            ->from(['{{%wishlist_items}}'])
            ->where(['not', ['elementClass' => null]])
            ->column();

        // Stored class names can outlive the plugin that registered them
        return $this->_savedElementTypes = array_values(array_filter($elementTypes, fn(string $class) => WidgetHelper::isAvailableElementType($class)));
    }


    // Private Methods
    // =========================================================================

    private function _normalizeCriteria(array $criteria): array
    {
        $allowed = ['listTypeId', 'listType', 'elementType', 'siteId', 'since', 'limit'];

        if ($unknown = array_diff(array_keys($criteria), $allowed)) {
            throw new InvalidArgumentException('Unsupported Wishlist stats criteria: ' . implode(', ', $unknown) . '.');
        }

        if (isset($criteria['listType'])) {
            $listTypeIds = [];

            foreach ((array)$criteria['listType'] as $handle) {
                // An unknown handle matches nothing, rather than silently widening the results to every list type
                $listTypeIds[] = Wishlist::$plugin->getListTypes()->getListTypeByHandle((string)$handle)?->id ?? 0;
            }

            $criteria['listTypeId'] = isset($criteria['listTypeId'])
                ? array_values(array_intersect((array)$criteria['listTypeId'], $listTypeIds))
                : $listTypeIds;

            unset($criteria['listType']);
        }

        if (isset($criteria['since']) && !$criteria['since'] instanceof DateTime) {
            // Assume dates without a time zone are in the system time zone, like Craft's own date params
            $since = DateTimeHelper::toDateTime($criteria['since'], true);

            if (!$since) {
                throw new InvalidArgumentException('Invalid Wishlist stats `since` date.');
            }

            $criteria['since'] = $since;
        }

        if (isset($criteria['limit'])) {
            $criteria['limit'] = max(1, (int)$criteria['limit']);
        }

        return $criteria;
    }

    private function _listQuery(array $criteria): Query
    {
        $query = (new Query())
            ->from(['lists' => '{{%wishlist_lists}}'])
            ->innerJoin(['listElements' => Table::ELEMENTS], '[[listElements.id]] = [[lists.id]]')
            ->where([
                'listElements.dateDeleted' => null,
                'listElements.draftId' => null,
            ]);

        if (isset($criteria['listTypeId'])) {
            $query->andWhere(['lists.typeId' => $criteria['listTypeId']]);
        }

        return $query;
    }

    private function _itemQuery(array $criteria): Query
    {
        // Items belong to a live list, and point at an element that still exists outside the trash
        $query = $this->_listQuery($criteria)
            ->innerJoin(['items' => '{{%wishlist_items}}'], '[[items.listId]] = [[lists.id]]')
            ->innerJoin(['itemElements' => Table::ELEMENTS], '[[itemElements.id]] = [[items.id]]')
            ->innerJoin(['savedElements' => Table::ELEMENTS], '[[savedElements.id]] = [[items.elementId]]')
            ->andWhere([
                'itemElements.dateDeleted' => null,
                'itemElements.draftId' => null,
                'savedElements.dateDeleted' => null,
            ]);

        if (isset($criteria['elementType'])) {
            // Use the saved element's own type. The class stored on an item can be missing or out of date, such as for
            // items added in the control panel before 3.2.0.
            $query->andWhere(['savedElements.type' => $criteria['elementType']]);
        }

        if (isset($criteria['siteId'])) {
            $query->andWhere(['items.elementSiteId' => $criteria['siteId']]);
        }

        if (isset($criteria['since'])) {
            $query->andWhere(['>=', 'items.dateCreated', Db::prepareDateForDb($criteria['since'])]);
        }

        return $query;
    }
}
