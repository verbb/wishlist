<?php
namespace verbb\wishlist\elements\db;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\Item;
use verbb\wishlist\helpers\ElementPermissions;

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
}
