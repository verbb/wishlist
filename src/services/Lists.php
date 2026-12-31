<?php
namespace verbb\wishlist\services;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\Item;
use verbb\wishlist\elements\ListElement;
use verbb\wishlist\elements\db\ListQuery;
use verbb\wishlist\models\ListType;
use verbb\wishlist\models\Settings;

use Craft;
use craft\base\Component;
use craft\base\ElementInterface;
use craft\db\Query;
use craft\elements\User as UserElement;
use craft\helpers\ArrayHelper;
use craft\helpers\ConfigHelper;
use craft\helpers\DateTimeHelper;
use craft\helpers\Db;

use yii\base\InvalidArgumentException;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\base\UnknownPropertyException;
use yii\db\Expression;
use yii\web\Cookie;
use yii\web\UserEvent;

use DateTime;
use Throwable;
use TypeError;

class Lists extends Component
{
    // Properties
    // =========================================================================

    protected string $listName = 'wishlist_list';
    private array $_storedLists = [];
    private array $_storedListIds = [];
    private array $_storedTypeIds = [];
    private array $_savedElements = [];


    // Public Methods
    // =========================================================================

    public function getListById(int $id, ?int $siteId = null): ?ListElement
    {
        return Craft::$app->getElements()->getElementById($id, ListElement::class, $siteId);
    }

    /**
     * Returns a list as it's currently stored, for checking permissions on its items. The list is only loaded once, as
     * element indexes check several permissions for every item.
     */
    public function getStoredList(int $id): ?ListElement
    {
        if (!array_key_exists($id, $this->_storedLists)) {
            $this->_storedLists[$id] = ListElement::find()->id($id)->status(null)->one();
        }

        return $this->_storedLists[$id];
    }

    /**
     * Returns the ID of the list an item is currently stored in, for checking permissions. Like `getStoredList()`, it's
     * only looked up once.
     */
    public function getStoredListId(int $itemId): int
    {
        return $this->_storedListIds[$itemId] ??= (int)(new Query())
            ->select(['listId'])
            ->from(['{{%wishlist_items}}'])
            ->where(['id' => $itemId])
            ->scalar();
    }

    /**
     * Returns the ID of the list type a list is currently stored with, for checking permissions. Like
     * `getStoredList()`, it's only looked up once.
     */
    public function getStoredTypeId(int $listId): int
    {
        return $this->_storedTypeIds[$listId] ??= (int)(new Query())
            ->select(['typeId'])
            ->from(['{{%wishlist_lists}}'])
            ->where(['id' => $listId])
            ->scalar();
    }

    public function clearStoredLists(): void
    {
        $this->_storedLists = [];
        $this->_storedListIds = [];
        $this->_storedTypeIds = [];
    }

    public function saveElement(ElementInterface $element, bool $runValidation = true, bool $propagate = true): bool
    {
        $updateListSearchIndexes = Wishlist::$plugin->getSettings()->updateListSearchIndexes;

        return Craft::$app->getElements()->saveElement($element, $runValidation, $propagate, $updateListSearchIndexes);
    }

    public function getUserList(array $params = []): ListElement
    {
        $hasListType = isset($params['listType']);

        // Ensure that the params are populated with the correct list type
        $listType = $this->_getListType($params);

        // A list requested by its ID can be any of the visitor's lists, so only limit the query to a list type when
        // no ID is given, or when a list type was asked for as well.
        $queryParams = $params;

        if (empty($params['id']) || $hasListType) {
            $queryParams['type'] = $listType;
        }

        // Returns the current users list (logged-in or guest).
        $query = $this->getListQueryForUser($queryParams);

        if ($list = $query->one()) {
            return $list;
        }

        // Otherwise, create a new list (unsaved) so we can action things with. It mustn't carry a requested ID, as
        // that would make it look like the stored list with that ID.
        unset($params['id'], $params['uid'], $params['type'], $params['typeId']);

        $list = $this->createList(['type' => $listType]);

        // Keep the values a list can hold, such as a title or custom field. Params that only work on a query, such as
        // `orderBy`, `with` or a date range, can't be set on an element, so skip them.
        foreach ($params as $name => $value) {
            try {
                $list->$name = $value;
            } catch (InvalidCallException|TypeError|UnknownPropertyException) {
                continue;
            }
        }

        return $list;
    }

    public function getListQueryForUser(array $params = []): ListQuery
    {
        $query = ListElement::find();

        $currentUser = Craft::$app->getUser()->getIdentity();

        if ($currentUser) {
            $query->userId($currentUser->id);
        } else {
            $query->sessionId($this->getSessionId());
            $query->userId(':empty:');
        }

        Craft::configure($query, $params);

        return $query;
    }

    public function createList(array $params = []): ListElement
    {
        $listType = $params['type'] ?? $this->_getListType($params);
        $currentUser = Craft::$app->getUser()->getIdentity();

        $list = new ListElement();
        $list->reference = $this->generateReferenceNumber();
        $list->typeId = $listType->id;
        $list->title = $listType->name;
        $list->sessionId = $currentUser ? null : $this->getSessionId();

        $list->lastIp = Craft::$app->getRequest()->userIP;
        $list->userId = $currentUser->id ?? null;

        Craft::configure($list, $params);

        return $list;
    }

    public function getInUserLists(ElementInterface $element): bool
    {
        return isset($this->_getSavedElements()[$element->id . '-' . $element->siteId]);
    }

    public function clearSavedElements(): void
    {
        $this->_savedElements = [];
    }

    public function isListOwner(ListElement $list): bool
    {
        $currentUser = Craft::$app->getUser()->getIdentity();

        if ($currentUser) {
            return $list->userId !== null && (int)$list->userId === (int)$currentUser->id;
        }

        $sessionId = $this->getSessionId();

        return $list->userId === null &&
            is_string($list->sessionId) && $list->sessionId !== '' &&
            is_string($sessionId) && $sessionId !== '' &&
            hash_equals($list->sessionId, $sessionId);
    }

    public function canManageOthersList(ListElement $list): bool
    {
        if (Craft::$app->getUser()->getIsAdmin()) {
            return true;
        }

        $type = $list->getType();

        return $type && Craft::$app->getUser()->checkPermission('wishlist-manageOthersListType:' . $type->uid);
    }

    public function canModifyListContent(ListElement $list): bool
    {
        return $this->isListOwner($list) || $this->canManageOthersList($list);
    }

    public function hasMatchingReference(ListElement $list, mixed $reference): bool
    {
        return is_string($list->reference) && $list->reference !== '' &&
            is_string($reference) && $reference !== '' &&
            hash_equals($list->reference, $reference);
    }

    public function purgeInactiveLists(): int
    {
        $doPurge = Wishlist::$plugin->getSettings()->purgeInactiveLists;

        if ($doPurge) {
            // Allow batch processing for large items/lists
            $limit = 200;
            $listCount = 0;
            $checkUserLists = true;

            do {
                $listIds = $this->_getListsIdsToPurge($limit, $checkUserLists);

                // Taken from craft\services\Elements::deleteElement(); Using the method directly
                // takes too many resources since it retrieves the list before deleting it.

                // Get element IDs for items first before foreign keys remove their list rows. Include items removed
                // from the list (soft-deleted), which would otherwise keep their element rows. An empty list ID param
                // wouldn't filter the query at all, so only look up items when there are lists to purge.
                $itemIds = [];

                if ($listIds) {
                    $itemIds = Item::find()
                        ->listId($listIds)
                        ->status(null)
                        ->trashed(null)
                        ->ids();
                }

                // Delete the elements' table rows, which will cascade across all other InnoDB tables
                Db::delete('{{%elements}}', ['id' => $listIds]);

                // Craft doesn't know about rows that are deleted directly, so clear its element caches here
                if ($listIds) {
                    Craft::$app->getElements()->invalidateCachesForElementType(ListElement::class);
                }

                if ($itemIds) {
                    Craft::$app->getElements()->invalidateCachesForElementType(Item::class);
                }

                // The searchindex table is probably MyISAM, though
                Db::delete('{{%searchindex}}', ['elementId' => $listIds]);

                // Remove all items for lists. `wishlist_items` will take care of itself
                Db::delete('{{%elements}}', ['id' => $itemIds]);

                $listCount = $listCount + count($listIds);
            } while ($listIds);

            $this->clearStoredLists();
            $this->clearSavedElements();

            return $listCount;
        }

        return 0;
    }

    public function touchList(int $listId): void
    {
        Db::update('{{%wishlist_lists}}', [
            'dateUpdated' => Db::prepareDateForDb(new DateTime()),
        ], ['id' => $listId]);

        Wishlist::$plugin->getPdf()->invalidateListCache($listId);

        $this->clearSavedElements();
    }

    public function generateReferenceNumber(): string
    {
        return Craft::$app->getSecurity()->generateRandomString(10);
    }

    public function generateSessionId(): string
    {
        return Craft::$app->getSecurity()->generateRandomString(32);
    }

    public function loginHandler(UserEvent $event): void
    {
        $user = $event->identity;

        // Consolidate lists to the user
        $this->consolidateListsToUser($user);
    }

    public function consolidateListsToUser(UserElement $user, ?array $lists = null): bool
    {
        $listsChanged = false;
        $itemsChanged = false;

        try {
            /* @var Settings $settings */
            $settings = Wishlist::$plugin->getSettings();
            $db = Craft::$app->getDb();

            // Try and find the default list for the guest
            $sessionId = $this->_getExistingSessionId();

            if ($sessionId) {
                $migratedListIds = (new Query())
                    ->select(['id'])
                    ->from(['{{%wishlist_lists}}'])
                    ->where(['sessionId' => $sessionId, 'userId' => null])
                    ->column();

                $listsChanged = Db::update('{{%wishlist_lists}}', ['userId' => $user->id, 'sessionId' => null], ['sessionId' => $sessionId, 'userId' => null]) > 0;

                foreach ($migratedListIds as $migratedListId) {
                    $this->touchList((int)$migratedListId);
                }

                // Once an account owns the lists, the old guest bearer must no longer remain usable.
                $this->_clearSessionId();

                Wishlist::info('Moving guest lists for session "' . $sessionId . '" to user "' . $user->id . '"');
            }

            if ($settings->mergeLastListOnLogin) {
                // Check if we've now got multiple lists for a logged-in user. We need to merge them
                $listTypes = Wishlist::$plugin->getListTypes()->getAllListTypes();

                // We want to merge lists per list type
                foreach ($listTypes as $listType) {
                    $userLists = ListElement::find()
                        ->userId($user->id)
                        ->typeId($listType->id)
                        ->orderBy('dateCreated asc')
                        ->all();

                    if ($userLists) {
                        $oldestList = $userLists[0];
                        $oldestListChanged = false;

                        // Update all list items to belong to the oldest list
                        foreach ($userLists as $userList) {
                            // Ensure that we check against the title - they should be the same to merge
                            if ($oldestList->id != $userList->id && $oldestList->title == $userList->title) {
                                if (Db::update('{{%wishlist_items}}', ['listId' => $oldestList->id], ['listId' => $userList->id])) {
                                    $itemsChanged = true;
                                }

                                $listsChanged = true;
                                $oldestListChanged = true;

                                // Delete the newer list, now the items have been moved off
                                Db::delete('{{%elements}}', ['id' => $userList->id]);
                            }

                            // Now, check if there are any duplicates, and we should check. We ditch the oldest item(s).
                            if (!$settings->allowDuplicates) {
                                $db->getSchema()->refresh();

                                // Skip drafts, as a pending edit of an item has its own row that matches the item it belongs to
                                $duplicateItems = $db->createCommand("
                                    SELECT wishlist_items.*
                                    FROM {{%wishlist_items}} [[wishlist_items]]
                                    JOIN (SELECT [[listId]], [[elementId]], [[optionsSignature]], COUNT(*)
                                        FROM {{%wishlist_items}} [[wishlist_items]]
                                        JOIN {{%elements}} [[elements]] ON [[elements.id]] = [[wishlist_items.id]]
                                        WHERE [[elements.dateDeleted]] IS NULL 
                                        AND [[elements.draftId]] IS NULL
                                        AND [[listId]] = :list_id
                                        GROUP BY [[listId]], [[elementId]], [[optionsSignature]]
                                        HAVING count(*) > 1 ) temp
                                    ON [[wishlist_items.listId]] = [[temp.listId]]
                                    AND [[wishlist_items.elementId]] = [[temp.elementId]]
                                    AND [[wishlist_items.optionsSignature]] = [[temp.optionsSignature]]
                                    JOIN {{%elements}} [[elements]] ON [[elements.id]] = [[wishlist_items.id]]
                                    WHERE [[elements.dateDeleted]] IS NULL 
                                    AND [[elements.draftId]] IS NULL
                                    ORDER BY CASE WHEN [[wishlist_items.elementSiteId]] IS NULL THEN 1 ELSE 0 END, [[elements.dateUpdated]] DESC
                                    ", [':list_id' => $oldestList->id])->queryAll();

                                // Save the first occurrence (newest updated) for each item and site. Older items can be missing a site,
                                // so they're sorted last and only kept when the list has no other copy of the element.
                                // The element's date is the one to sort by, as an item's own date changes when it's moved to another list,
                                // and doesn't change when only its custom fields are edited.
                                $processedItems = [];

                                foreach ($duplicateItems as $duplicateItem) {
                                    $key = implode('_', [$duplicateItem['listId'], $duplicateItem['elementId'], $duplicateItem['optionsSignature']]);

                                    $siteId = $duplicateItem['elementSiteId'];

                                    // If first occurrence, save and delete all instances
                                    if ($siteId ? !isset($processedItems[$key][$siteId]) : !isset($processedItems[$key])) {
                                        $processedItems[$key][$siteId ?? 0] = $duplicateItem;

                                        continue;
                                    }

                                    // Soft-delete the element and its drafts, just for safety
                                    $now = new DateTime();

                                    Db::update('{{%elements}}', ['dateDeleted' => Db::prepareDateForDb($now)], ['or', ['id' => $duplicateItem['id']], ['canonicalId' => $duplicateItem['id']]]);
                                    $listsChanged = true;
                                    $itemsChanged = true;
                                    $oldestListChanged = true;
                                }
                            }
                        }

                        if ($oldestListChanged) {
                            $this->touchList($oldestList->id);
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            Wishlist::error('{e} - {f}: {l}.', ['e' => $e->getMessage(), 'f' => $e->getFile(), 'l' => $e->getLine()]);
        }

        // Craft doesn't know about rows that are changed directly. Do this after an error too, as some may have changed by then.
        if ($listsChanged) {
            Craft::$app->getElements()->invalidateCachesForElementType(ListElement::class);
        }

        if ($itemsChanged) {
            Craft::$app->getElements()->invalidateCachesForElementType(Item::class);
        }

        $this->clearStoredLists();
        $this->clearSavedElements();

        return true;
    }


    // Private Methods
    // =========================================================================

    private function getSessionId(): string
    {
        $sessionId = $this->_getExistingSessionId();

        if (!$sessionId) {
            $sessionId = $this->generateSessionId();
            Craft::$app->getSession()->set($this->listName, $sessionId);
            $this->_setSessionCookie($sessionId);
        }

        return $sessionId;
    }

    private function _getExistingSessionId(): ?string
    {
        $session = Craft::$app->getSession();
        $sessionId = $session->get($this->listName);

        if ($this->_isValidSessionId($sessionId)) {
            return $sessionId;
        }

        if ($sessionId !== null) {
            $this->_clearSessionId();
        }

        $sessionId = Craft::$app->getRequest()->getRawCookies()->getValue('Wishlist:sessionId');

        if (!$this->_isValidSessionId($sessionId)) {
            if ($sessionId !== null) {
                $this->_clearSessionId();
            }

            return null;
        }

        // Restore the durable guest identity and reissue the cookie with current security flags.
        $session->set($this->listName, $sessionId);
        $this->_setSessionCookie($sessionId);

        return $sessionId;
    }

    private function _isValidSessionId(mixed $sessionId): bool
    {
        // Legacy migrations copied earlier guest identifiers verbatim into this 32-character column.
        return is_string($sessionId) && $sessionId !== '' && strlen($sessionId) <= 32;
    }

    private function _setSessionCookie(string $sessionId): void
    {
        /* @var Settings $settings */
        $settings = Wishlist::$plugin->getSettings();

        $configInterval = ConfigHelper::durationInSeconds($settings->cookieExpiry);

        // A zero expiry keeps the cookie session-based.
        $expiry = $configInterval === 0 ? 0 : time() + $configInterval;

        $cookie = Craft::createObject(Craft::cookieConfig([
            'class' => Cookie::class,
            'name' => 'Wishlist:sessionId',
            'value' => $sessionId,
            'httpOnly' => true,
            'expire' => $expiry,
        ]));

        Craft::$app->getResponse()->getRawCookies()->add($cookie);
    }

    private function _clearSessionId(): void
    {
        Craft::$app->getSession()->remove($this->listName);

        // Use Craft's cookie configuration so custom path/domain settings are also cleared.
        $cookie = Craft::createObject(Craft::cookieConfig([
            'class' => Cookie::class,
            'name' => 'Wishlist:sessionId',
            'httpOnly' => true,
        ]));

        Craft::$app->getResponse()->getRawCookies()->remove($cookie);
    }

    private function _getSavedElements(): array
    {
        $currentUser = Craft::$app->getUser()->getIdentity();
        $key = $currentUser ? 'user:' . $currentUser->id : 'session:' . $this->getSessionId();

        if (isset($this->_savedElements[$key])) {
            return $this->_savedElements[$key];
        }

        $this->_savedElements[$key] = [];

        // Get all lists for the current user (session).
        $userListIds = $this->getListQueryForUser()->ids();

        if ($userListIds) {
            // Load every saved element at once, as templates check each element in a listing
            $items = Item::find()
                ->select(['wishlist_items.elementId', 'wishlist_items.elementSiteId'])
                ->listId($userListIds)
                ->asArray()
                ->all();

            foreach ($items as $item) {
                $this->_savedElements[$key][$item['elementId'] . '-' . $item['elementSiteId']] = true;
            }
        }

        return $this->_savedElements[$key];
    }

    private function _getListType(array &$params = []): ListType
    {
        // Normalize from templates, where `listType` is more user-friendly and unambiguous to `type``.
        $typeHandle = ArrayHelper::remove($params, 'listType');

        // Ensure that we resolve the list type correctly. Both lookups can return null, so fail with a clear message
        // instead of a return type error from this method.
        if ($typeHandle) {
            $listType = Wishlist::$plugin->getListTypes()->getListTypeByHandle($typeHandle);

            if (!$listType) {
                throw new InvalidArgumentException('Invalid list type handle “' . $typeHandle . '”.');
            }

            return $listType;
        }

        $listType = Wishlist::$plugin->getListTypes()->getDefaultListType();

        if (!$listType) {
            throw new InvalidConfigException('No default list type is set.');
        }

        return $listType;
    }

    private function _getListsIdsToPurge(int $limit, bool &$checkUserLists): array
    {
        /* @var Settings $settings */
        $settings = Wishlist::$plugin->getSettings();

        // Use a SQL literal so Yii does not quote `1` as a column identifier. Items removed from a list are only
        // soft-deleted and keep their row until garbage collection hard-deletes them, so skip trashed items.
        $validItemsQuery = (new Query())
            ->select(new Expression('1'))
            ->from(['items' => '{{%wishlist_items}}'])
            ->innerJoin(['itemElements' => '{{%elements}}'], '[[itemElements.id]] = [[items.id]]')
            ->where('[[items.listId]] = [[lists.id]]')
            ->andWhere(['not', ['items.elementId' => null]])
            ->andWhere(['itemElements.dateDeleted' => null]);

        // As with Craft's own purge settings, a duration of zero means those lists are never purged
        $userIds = [];
        $guestIds = [];

        if ($configInterval = ConfigHelper::durationInSeconds($settings->purgeInactiveListsDuration)) {
            $edge = new DateTime();
            $interval = DateTimeHelper::toDateInterval($configInterval);
            $edge->sub($interval);

            $query = (new Query())
                ->select(['lists.id'])
                ->from(['lists' => '{{%wishlist_lists}}'])
                ->where('[[lists.dateUpdated]] <= :edge', ['edge' => Db::prepareDateForDb($edge)])
                ->andWhere(['not', ['lists.userId' => null]])
                ->limit($limit);

            if ($settings->purgeEmptyListsOnly) {
                $query->andWhere(['not exists', clone $validItemsQuery]);
            }

            $userIds = $checkUserLists ? $query->column() : [];
        }

        // A batch that isn't full has the last of the user lists. Old ones that still have items are never purged, so
        // looking again for each batch of guest lists would check all of those each time.
        $checkUserLists = count($userIds) >= $limit;

        if ($configInterval = ConfigHelper::durationInSeconds($settings->purgeInactiveGuestListsDuration)) {
            $edge = new DateTime();
            $interval = DateTimeHelper::toDateInterval($configInterval);
            $edge->sub($interval);

            $query = (new Query())
                ->select(['lists.id'])
                ->from(['lists' => '{{%wishlist_lists}}'])
                ->where('[[lists.dateUpdated]] <= :edge', ['edge' => Db::prepareDateForDb($edge)])
                ->andWhere(['lists.userId' => null])
                ->limit($limit ? max(0, $limit - count($userIds)) : null);

            if ($settings->purgeEmptyGuestListsOnly) {
                $query->andWhere(['not exists', clone $validItemsQuery]);
            }

            $guestIds = $query->column();
        }

        return array_values(array_unique(array_merge($userIds, $guestIds)));
    }

}
