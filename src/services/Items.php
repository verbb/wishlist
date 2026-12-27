<?php
namespace verbb\wishlist\services;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\Item;
use verbb\wishlist\elements\ListElement;
use verbb\wishlist\events\ModifySupportedElementTypesEvent;

use Craft;
use craft\base\Element;
use craft\base\Component;
use craft\base\ElementInterface;
use craft\base\NestedElementInterface;
use craft\db\Query;
use craft\db\Table;
use craft\events\DeleteSiteEvent;
use craft\events\MergeElementsEvent;
use craft\helpers\ArrayHelper;
use craft\helpers\Db;
use craft\helpers\Json;
use craft\models\Site;

use Throwable;

class Items extends Component
{
    // Constants
    // =========================================================================

    public const EVENT_MODIFY_SUPPORTED_ELEMENT_TYPES = 'modifySupportedElementTypes';


    // Properties
    // =========================================================================

    private array $_siteTransfers = [];


    // Public Methods
    // =========================================================================

    public function getItemById(int $id, ?int $siteId = null): ?Item
    {
        return Craft::$app->getElements()->getElementById($id, Item::class, $siteId);
    }

    public function saveElement(ElementInterface $element, bool $runValidation = true, bool $propagate = true): bool
    {
        $updateItemSearchIndexes = Wishlist::$plugin->getSettings()->updateItemSearchIndexes;

        return Craft::$app->getElements()->saveElement($element, $runValidation, $propagate, $updateItemSearchIndexes);
    }

    public function deleteItemsForList(int $listId, ?int $siteId = null, array $exceptItemIds = []): bool
    {
        $query = Item::find()
            ->listId($listId)
            ->status(null);

        if ($exceptItemIds) {
            $query->id(array_merge(['not'], $exceptItemIds));
        }

        // Include items whose linked element is in the trash. They're hidden from the list until the element is
        // restored, so leaving them behind would bring them back into a cleared list. Delete the loaded elements
        // directly, as a lookup by ID would apply the same trashed-element filter again.
        $query->trashedElement = true;

        $success = true;

        foreach ($query->all() as $item) {
            // An event listener can refuse to delete an item. Carry on, so the others are still removed.
            if (!Craft::$app->getElements()->deleteElement($item)) {
                $success = false;
            }
        }

        return $success;
    }

    public function createItem(ListElement $list, ElementInterface $element, array $params = []): Item
    {
        $item = new Item();
        $item->listId = $list->id;
        $item->elementId = $element->id;
        $item->elementSiteId = $element->siteId;
        $item->elementClass = $element::class;

        $fields = ArrayHelper::remove($params, 'fields');

        if ($fields) {
            $item->setFieldValues($fields);
        }

        Craft::configure($item, $params);

        return $item;
    }

    public function getOptionsSignature(array $options = []): string
    {
        ksort($options);

        return md5(Json::encode($options));
    }

    public function getSupportedElementTypes(): array
    {
        $elementTypes = Craft::$app->getElements()->getAllElementTypes();

        ArrayHelper::removeValue($elementTypes, Item::class);
        ArrayHelper::removeValue($elementTypes, ListElement::class);

        $event = new ModifySupportedElementTypesEvent([
            'types' => $elementTypes,
        ]);
        $this->trigger(self::EVENT_MODIFY_SUPPORTED_ELEMENT_TYPES, $event);

        return $event->types;
    }

    /**
     * Whether a linked element may be added from a front-end request.
     *
     * Nested elements inherit the lifecycle and public visibility of their
     * root owner. An explicitly allowed non-live root owner does not also
     * require the non-public opt-out, because that state cannot have a public
     * URL.
     */
    public function canAddElementFromSite(ElementInterface $element, ?Site $currentSite = null): bool
    {
        if (!in_array($element::class, $this->getSupportedElementTypes(), true)) {
            return false;
        }

        $settings = Wishlist::$plugin->getSettings();
        $currentSite ??= Craft::$app->getSites()->getCurrentSite();
        $elements = [$element];
        $rootOwner = $this->_getRootOwner($element);

        if ($rootOwner !== $element) {
            $elements[] = $rootOwner;
        }

        $rootOwnerHasExplicitlyAllowedState = false;

        foreach ($elements as $candidate) {
            if ($candidate::isLocalized() && $candidate->siteId !== $currentSite->id && !$settings->allowCrossSiteElements) {
                return false;
            }

            if ($candidate->getIsDraft()) {
                if (!$settings->allowDraftElements) {
                    return false;
                }

                $rootOwnerHasExplicitlyAllowedState = $rootOwnerHasExplicitlyAllowedState || $candidate === $rootOwner;
            }

            if ($candidate->getIsRevision()) {
                if (!$settings->allowRevisionElements) {
                    return false;
                }

                $rootOwnerHasExplicitlyAllowedState = $rootOwnerHasExplicitlyAllowedState || $candidate === $rootOwner;
            }

            if ($this->_isInactiveElement($candidate)) {
                if (!$settings->allowInactiveElements) {
                    return false;
                }

                $rootOwnerHasExplicitlyAllowedState = $rootOwnerHasExplicitlyAllowedState || $candidate === $rootOwner;
            }
        }

        if ($rootOwnerHasExplicitlyAllowedState || $settings->allowNonPublicElements) {
            return true;
        }

        return $rootOwner->getUrl() !== null;
    }

    public function handleBeforeDeleteSite(DeleteSiteEvent $event): void
    {
        // Only this event says where the site's content is going, but nothing has moved yet and the deletion can still be
        // cancelled. Remember it for when the site has been deleted.
        $this->_siteTransfers[$event->site->id] = $event->transferContentTo;
    }

    public function handleAfterDeleteSite(DeleteSiteEvent $event): void
    {
        $siteId = $event->site->id;
        $transferContentTo = $this->_siteTransfers[$siteId] ?? null;
        unset($this->_siteTransfers[$siteId]);

        // There's nothing to follow if the content was deleted, or if the deletion came from project config
        if (!$transferContentTo) {
            return;
        }

        try {
            $this->_transferItems($siteId, $transferContentTo);
        } catch (Throwable $e) {
            // The site is already deleted, and an exception here would stop Craft from finishing
            Wishlist::error('Unable to move items from site {siteId} to site {transferContentTo}. {message}', [
                'siteId' => $siteId,
                'transferContentTo' => $transferContentTo,
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function handleAfterMergeElements(MergeElementsEvent $event): void
    {
        // Craft is still in its own transaction. If this throws, Craft undoes the merge and keeps both elements.
        $this->_moveItemsToElement($event->mergedElementId, $event->prevailingElementId);
    }


    // Private Methods
    // =========================================================================

    private function _transferItems(int $fromSiteId, int $toSiteId): void
    {
        // Craft only moves entries that weren't on any other site. Those now have a row for the new site and none for the old
        // one, while an entry that's on several sites still has both.
        $movedEntryIds = (new Query())
            ->select(['entries.id'])
            ->from(['entries' => Table::ENTRIES])
            ->innerJoin(['newSite' => Table::ELEMENTS_SITES], ['and', '[[newSite.elementId]] = [[entries.id]]', ['newSite.siteId' => $toSiteId]])
            ->leftJoin(['oldSite' => Table::ELEMENTS_SITES], ['and', '[[oldSite.elementId]] = [[entries.id]]', ['oldSite.siteId' => $fromSiteId]])
            ->where(['oldSite.id' => null]);

        $condition = ['and', ['elementSiteId' => $fromSiteId], ['elementId' => $movedEntryIds]];

        // Leave an item where it is if its list already has the same one for the new site
        if (!Wishlist::$plugin->getSettings()->allowDuplicates) {
            $duplicateIds = (new Query())
                ->select(['items.id'])
                ->from(['items' => '{{%wishlist_items}}'])
                ->innerJoin(['copies' => '{{%wishlist_items}}'], '[[copies.listId]] = [[items.listId]] AND [[copies.elementId]] = [[items.elementId]] AND [[copies.optionsSignature]] = [[items.optionsSignature]]')
                ->innerJoin(['copyElements' => Table::ELEMENTS], '[[copyElements.id]] = [[copies.id]]')
                ->where([
                    'items.elementSiteId' => $fromSiteId,
                    'items.elementId' => $movedEntryIds,
                    'copies.elementSiteId' => $toSiteId,
                    'copyElements.dateDeleted' => null,
                    'copyElements.draftId' => null,
                ])
                ->column();

            $condition[] = ['not', ['id' => $duplicateIds]];
        }

        // Keep the dates, as merging lists on login uses them to pick which copy to keep
        Db::update('{{%wishlist_items}}', ['elementSiteId' => $toSiteId], $condition, [], false);

        Wishlist::$plugin->getLists()->clearSavedElements();
    }

    private function _moveItemsToElement(int $fromElementId, int $toElementId): void
    {
        // An item looks for its element by class and site, so it can only follow to one of the same type that's on its site.
        // Older items can be missing a site.
        $query = (new Query())
            ->select(['items.id'])
            ->from(['items' => '{{%wishlist_items}}'])
            ->innerJoin(['fromElement' => Table::ELEMENTS], '[[fromElement.id]] = [[items.elementId]]')
            ->innerJoin(['toElement' => Table::ELEMENTS], ['and', '[[toElement.type]] = [[fromElement.type]]', ['toElement.id' => $toElementId]])
            ->where(['items.elementId' => $fromElementId])
            ->andWhere(['or',
                ['items.elementSiteId' => null],
                ['items.elementSiteId' => (new Query())->select(['siteId'])->from(Table::ELEMENTS_SITES)->where(['elementId' => $toElementId])],
            ]);

        // Leave an item where it is if its list already has the same one for the other element
        if (!Wishlist::$plugin->getSettings()->allowDuplicates) {
            $query->andWhere(['not exists', (new Query())
                ->from(['copies' => '{{%wishlist_items}}'])
                ->innerJoin(['copyElements' => Table::ELEMENTS], '[[copyElements.id]] = [[copies.id]]')
                ->where('[[copies.listId]] = [[items.listId]] AND [[copies.optionsSignature]] = [[items.optionsSignature]]')
                ->andWhere(['or', '[[copies.elementSiteId]] = [[items.elementSiteId]]', ['items.elementSiteId' => null]])
                ->andWhere([
                    'copies.elementId' => $toElementId,
                    'copyElements.dateDeleted' => null,
                    'copyElements.draftId' => null,
                ]),
            ]);
        }

        $itemIds = $query->column();

        if (!$itemIds) {
            return;
        }

        // Keep the dates, as merging lists on login uses them to pick which copy to keep
        foreach (array_chunk($itemIds, 1000) as $ids) {
            Db::update('{{%wishlist_items}}', ['elementId' => $toElementId], ['id' => $ids], [], false);
        }

        Wishlist::$plugin->getLists()->clearSavedElements();
        Craft::$app->getElements()->invalidateCachesForElementType(Item::class);
    }

    private function _getRootOwner(ElementInterface $element): ElementInterface
    {
        $rootOwner = $element;
        $visitedOwners = [];

        while ($rootOwner instanceof NestedElementInterface) {
            $objectId = spl_object_id($rootOwner);

            if (isset($visitedOwners[$objectId])) {
                break;
            }

            $visitedOwners[$objectId] = true;
            $primaryOwner = $rootOwner->getPrimaryOwner();

            if (!$primaryOwner || $primaryOwner === $rootOwner) {
                break;
            }

            $rootOwner = $primaryOwner;
        }

        return $rootOwner;
    }

    private function _isInactiveElement(ElementInterface $element): bool
    {
        if (!$element->enabled || $element->archived || $element->getEnabledForSite($element->siteId) === false) {
            return true;
        }

        $inactiveStatuses = [Element::STATUS_DISABLED, Element::STATUS_ARCHIVED];

        foreach (['STATUS_INACTIVE', 'STATUS_PENDING', 'STATUS_EXPIRED', 'STATUS_SUSPENDED', 'STATUS_LOCKED'] as $constant) {
            $constantName = $element::class . '::' . $constant;

            if (defined($constantName)) {
                $inactiveStatuses[] = constant($constantName);
            }
        }

        return in_array($element->getStatus(), $inactiveStatuses, true);
    }
}
