<?php
namespace verbb\wishlist\elements\db;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\Item;
use verbb\wishlist\helpers\ElementPermissions;

use craft\base\ElementInterface;
use craft\db\Query;
use craft\db\Table;
use craft\elements\db\ElementQuery;
use craft\helpers\Db;

class ItemQuery extends ElementQuery
{
    // Properties
    // =========================================================================

    public mixed $id = null;
    public mixed $elementId = null;
    public mixed $elementSiteId = null;
    public mixed $elementClass = null;
    public mixed $listId = null;
    public mixed $listTypeId = null;
    public mixed $listTypeHandle = null;
    public mixed $optionsSignature = null;
    public bool $enabled = true;
    public bool $trashedElement = false;

    // Items added in one request share a date, so the ID keeps them in the order they were added on every page
    protected array $defaultOrderBy = [
        'wishlist_items.dateCreated' => SORT_DESC,
        'wishlist_items.id' => SORT_ASC,
    ];

    private array $_untitledRows = [];
    private array $_linkedElements = [];


    // Public Methods
    // =========================================================================

    public function __set($name, $value)
    {
        switch ($name) {
            case 'options':
                $this->optionsSignature($value);

                break;
            default:
                parent::__set($name, $value);
        }
    }

    public function populate($rows): array
    {
        // An item loads its linked element when there was no title to join, such as for users, or items saved without a
        // site. Note those rows here, so `createElement()` can load their elements together.
        $this->_untitledRows = array_filter($rows, fn($row) => $this->_isUntitledRow($row));
        $this->_linkedElements = [];

        $elements = parent::populate($rows);

        // Eager-loading asks for arrays, then passes each one to `createElement()`, so only clear these for elements
        if (!$this->asArray) {
            $this->_untitledRows = [];
            $this->_linkedElements = [];
        }

        return $elements;
    }

    public function createElement(array $row): ElementInterface
    {
        // Without a match, the item still looks for its element by itself
        if ($this->_isUntitledRow($row) && $element = $this->_getLinkedElement($row)) {
            $row['element'] = $element;
        }

        return parent::createElement($row);
    }

    public function elementId($value): static
    {
        $this->elementId = $value;

        return $this;
    }

    public function elementSiteId($value): static
    {
        $this->elementSiteId = $value;

        return $this;
    }

    public function elementClass($value): static
    {
        $this->elementClass = $value;

        return $this;
    }

    public function listId($value): static
    {
        $this->listId = $value;

        return $this;
    }

    public function listTypeId($value): static
    {
        $this->listTypeId = $value;

        return $this;
    }

    public function listTypeHandle($value): static
    {
        $this->listTypeHandle = $value;

        return $this;
    }

    public function options($value): static
    {
        $this->optionsSignature($value);

        return $this;
    }

    public function optionsSignature($value): static
    {
        if (is_array($value)) {
            $value = Wishlist::$plugin->getItems()->getOptionsSignature($value);
        }

        $this->optionsSignature = $value;

        return $this;
    }

    public function trashedElement($value): static
    {
        $this->trashedElement = (bool)$value;

        return $this;
    }

    public function exists($db = null): bool
    {
        $cachedResult = $this->getCachedResult();

        if ($cachedResult !== null) {
            return !empty($cachedResult);
        }

        // Craft replaces the subquery's select here, which removes the `elementTitle` alias that sorting by title relies
        // on. The order can't change whether any items exist, so leave it out, as Craft does for `count()`.
        $orderBy = $this->orderBy;
        $this->orderBy = null;

        try {
            return parent::exists($db);
        } finally {
            $this->orderBy = $orderBy;
        }
    }


    // Protected Methods
    // =========================================================================

    protected function normalizeOrderBy($columns): array
    {
        $orderBy = [];

        // Items have no titles of their own, and `title` is ambiguous between the joined site tables. Sort by the
        // linked element's title instead, as the control panel's Title sort option does.
        foreach (parent::normalizeOrderBy($columns) as $column => $direction) {
            $orderBy[$column === 'title' ? 'elementTitle' : $column] = $direction;
        }

        return $orderBy;
    }

    protected function beforePrepare(): bool
    {
        $this->joinElementTable('wishlist_items');

        $this->subQuery->innerJoin('{{%wishlist_lists}} wishlist_lists', '[[wishlist_items.listId]] = [[wishlist_lists.id]]');
        $this->subQuery->innerJoin('{{%elements}} lists_elements', '[[wishlist_items.listId]] = [[lists_elements.id]]');

        // And join the element table for the linked element, in order to fetch non-deleted linked elements. This
        // belongs on the subquery, which applies `limit` and `offset`, so the filter runs before results are cut.
        $this->subQuery->leftJoin('{{%elements}} element_item', '[[wishlist_items.elementId]] = [[element_item.id]]');

        // Join the element sites table (again) for the linked element
        $this->query->leftJoin('{{%elements_sites}} element_item_sites', '[[wishlist_items.elementId]] = [[element_item_sites.elementId]] AND [[wishlist_items.elementSiteId]] = [[element_item_sites.siteId]]');

        // Join the list, so each item knows its list type without loading its list
        $this->query->leftJoin('{{%wishlist_lists}} item_lists', '[[wishlist_items.listId]] = [[item_lists.id]]');

        $this->query->select([
            'wishlist_items.id',
            'wishlist_items.elementId',
            'wishlist_items.elementSiteId',
            'wishlist_items.elementClass',
            'wishlist_items.listId',
            'wishlist_items.options',
            'wishlist_items.optionsSignature',
            'wishlist_items.dateCreated',
            'item_lists.typeId AS listTypeId',

            // Join the element's title onto the same query
            'element_item_sites.title AS elementTitle',
        ]);

        // Join the linked-to element's content
        $this->subQuery->leftJoin('{{%elements_sites}} element_content', '[[wishlist_items.elementId]] = [[element_content.elementId]] AND [[wishlist_items.elementSiteId]] = [[element_content.siteId]]');
        $this->subQuery->addSelect('element_content.title AS elementTitle');

        if ($this->id) {
            $this->subQuery->andWhere(Db::parseParam('wishlist_items.id', $this->id));
        }

        if ($this->elementId) {
            $this->subQuery->andWhere(Db::parseParam('wishlist_items.elementId', $this->elementId));
        }

        if ($this->elementSiteId) {
            $this->subQuery->andWhere(Db::parseParam('wishlist_items.elementSiteId', $this->elementSiteId));
        }

        if ($this->elementClass) {
            $this->subQuery->andWhere(Db::parseParam('wishlist_items.elementClass', $this->elementClass));
        }

        if ($this->listId) {
            $this->subQuery->andWhere(Db::parseParam('wishlist_items.listId', $this->listId));
        }

        // Items have no titles of their own, so Craft ignores `title`. Filter by the linked element's title instead.
        if (isset($this->title) && $this->title !== '') {
            $title = is_string($this->title) ? Db::escapeCommas($this->title) : $this->title;

            $this->subQuery->andWhere(Db::parseParam('element_content.title', $title, '=', true));
        }

        if ($this->optionsSignature) {
            $this->subQuery->andWhere(Db::parseParam('wishlist_items.optionsSignature', $this->optionsSignature));
        }

        if ($this->dateCreated) {
            $this->subQuery->andWhere(Db::parseDateParam('wishlist_items.dateCreated', $this->dateCreated));
        }

        if ($this->listTypeId) {
            $this->subQuery->andWhere(Db::parseParam('wishlist_lists.typeId', $this->listTypeId));
        }

        if ($this->listTypeHandle) {
            $this->subQuery->innerJoin('{{%wishlist_listtypes}} wishlist_listtypes', '[[wishlist_lists.typeId]] = [[wishlist_listtypes.id]]');

            $this->subQuery->andWhere(Db::parseParam('wishlist_listtypes.handle', $this->listTypeHandle));
        }

        $this->_applyElementReadPermissions();

        if (!$this->trashedElement) {
            $this->subQuery->andWhere(['element_item.dateDeleted' => null]);
        }

        // Ensure that we respect the trashed param, in case the list has been deleted. We don't update the item's deleted
        // status (but we probably should!). TODO: querying only trashed items won't work for example...
        if ($this->trashed === false) {
            $this->subQuery->andWhere(['lists_elements.dateDeleted' => null]);
        } elseif ($this->trashed === true) {
            $this->subQuery->andWhere(['not', ['lists_elements.dateDeleted' => null]]);
        }

        return parent::beforePrepare();
    }


    // Private Methods
    // =========================================================================

    private function _applyElementReadPermissions(): void
    {
        if (!ElementPermissions::isElementReadRequest(Item::class)) {
            return;
        }

        $this->subQuery->andWhere([
            'wishlist_lists.typeId' => Wishlist::$plugin->getListTypes()->getEditableListTypeIds(),
        ]);
    }

    private function _isUntitledRow(array $row): bool
    {
        return !empty($row['elementId']) && !isset($row['elementTitle']);
    }

    private function _getLinkedElement(array $row): ?ElementInterface
    {
        if ($this->_untitledRows) {
            $rows = $this->_untitledRows;
            $this->_untitledRows = [];

            // A single item does the same thing by itself
            if (count($rows) > 1) {
                $this->_loadLinkedElements($rows);
            }
        }

        return $this->_linkedElements[$this->_getLinkedElementKey($row)] ?? null;
    }

    private function _loadLinkedElements(array $rows): void
    {
        // Items from earlier versions can be missing their element type as well
        $unknownIds = array_column(array_filter($rows, fn($row) => !isset($row['elementClass'])), 'elementId');
        $elementTypes = [];

        if ($unknownIds) {
            $elementTypes = (new Query())
                ->select(['type'])
                ->from([Table::ELEMENTS])
                ->where(['id' => $unknownIds])
                ->indexBy('id')
                ->column();
        }

        $keys = [];

        foreach ($rows as $row) {
            $elementType = $row['elementClass'] ?? $elementTypes[$row['elementId']] ?? null;

            if ($elementType && class_exists($elementType)) {
                $keys[$elementType][$row['elementSiteId'] ?? ''][$row['elementId']][] = $this->_getLinkedElementKey($row);
            }
        }

        foreach ($keys as $elementType => $keysBySite) {
            foreach ($keysBySite as $siteId => $keysById) {
                // Use the same params as `Elements::getElementById()`, which `Item::getElement()` uses
                $elements = $elementType::find()
                    ->id(array_keys($keysById))
                    ->siteId($siteId ?: null)
                    ->status(null)
                    ->drafts(null)
                    ->provisionalDrafts(null)
                    ->revisions(null)
                    ->all();

                foreach ($elements as $element) {
                    // These are only together because of the items, so they aren't each other's next or previous element
                    $element->setNext(false);
                    $element->setPrev(false);

                    $this->_linkedElements += array_fill_keys($keysById[$element->id], $element);
                }
            }
        }
    }

    private function _getLinkedElementKey(array $row): string
    {
        return implode('-', [$row['elementClass'] ?? '', $row['elementSiteId'] ?? '', $row['elementId']]);
    }
}
