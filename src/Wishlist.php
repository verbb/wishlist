<?php
namespace verbb\wishlist;

use verbb\wishlist\base\PluginTrait;
use verbb\wishlist\controllers\UsersController as WishlistUsersController;
use verbb\wishlist\elements\ListElement;
use verbb\wishlist\elements\Item;
use verbb\wishlist\fieldlayoutelements\OptionsField;
use verbb\wishlist\gql\interfaces\ListInterface;
use verbb\wishlist\gql\interfaces\ItemInterface;
use verbb\wishlist\gql\queries\ListQuery;
use verbb\wishlist\gql\queries\ItemQuery;
use verbb\wishlist\helpers\ProjectConfigData;
use verbb\wishlist\integrations\feedme\WishlistItem as FeedMeWishlistItem;
use verbb\wishlist\integrations\feedme\WishlistList as FeedMeWishlistList;
use verbb\wishlist\models\Settings;
use verbb\wishlist\services\ListTypes;
use verbb\wishlist\variables\WishlistVariable;
use verbb\wishlist\widgets\MostSaved;
use verbb\wishlist\widgets\Usage;

use Craft;
use craft\base\Element;
use craft\base\Model;
use craft\base\Plugin;
use craft\console\Application as ConsoleApplication;
use craft\console\Controller as ConsoleController;
use craft\console\controllers\ResaveController;
use craft\controllers\UsersController;
use craft\events\DefineConsoleActionsEvent;
use craft\events\DefineEditUserScreensEvent;
use craft\events\DefineFieldLayoutFieldsEvent;
use craft\events\DefineMetadataEvent;
use craft\events\DeleteSiteEvent;
use craft\events\RebuildConfigEvent;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterEmailMessagesEvent;
use craft\events\RegisterGqlQueriesEvent;
use craft\events\RegisterGqlSchemaComponentsEvent;
use craft\events\RegisterGqlTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\enums\CmsEdition;
use craft\helpers\UrlHelper;
use craft\models\FieldLayout;
use craft\services\Dashboard;
use craft\services\Elements;
use craft\services\Fields;
use craft\services\Gc;
use craft\services\Gql;
use craft\services\ProjectConfig;
use craft\services\Sites;
use craft\services\SystemMessages;
use craft\services\UserPermissions;
use craft\web\UrlManager;
use craft\web\twig\variables\CraftVariable;

use yii\base\Event;
use yii\web\User;

use craft\feedme\events\RegisterFeedMeElementsEvent;
use craft\feedme\services\Elements as FeedMeElements;

class Wishlist extends Plugin
{
    // Properties
    // =========================================================================

    public bool $hasCpSection = true;
    public bool $hasCpSettings = true;
    public string $schemaVersion = '1.1.6';
    public string $minVersionRequired = '1.4.11';


    // Traits
    // =========================================================================

    use PluginTrait;


    // Public Methods
    // =========================================================================

    public function init(): void
    {
        parent::init();

        self::$plugin = $this;

        $this->_registerSessionEventListeners();
        $this->_registerEmailMessages();
        $this->_registerVariables();
        $this->_registerElementEventListeners();
        $this->_registerElementTypes();
        $this->_registerProjectConfigEventHandlers();
        $this->_registerGarbageCollection();
        $this->_registerSiteEventListeners();
        $this->_registerTemplateHooks();
        $this->_registerGraphQl();
        $this->_registerFeedMeSupport();

        if (Craft::$app->getRequest()->getIsCpRequest()) {
            $this->_registerCpRoutes();
            $this->_registerFieldLayoutListener();
            $this->_registerWidgets();
            $this->_registerElementMetadata();
        }

        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->_registerResaveCommand();
        }

        if (Craft::$app->edition !== CmsEdition::Solo) {
            $this->_registerPermissions();
        }
    }

    public function getPluginName(): string
    {
        return Craft::t('wishlist', $this->getSettings()->pluginName);
    }

    public function getSettingsResponse(): mixed
    {
        return Craft::$app->getResponse()->redirect(UrlHelper::cpUrl('wishlist/settings'));
    }

    public function getCpNavItem(): ?array
    {
        $nav = parent::getCpNavItem();

        $nav['label'] = $this->getPluginName();

        if (Craft::$app->getUser()->checkPermission('wishlist-manageLists')) {
            $nav['subnav']['lists'] = [
                'label' => Craft::t('wishlist', 'Lists'),
                'url' => 'wishlist/lists',
            ];
        }

        if (Craft::$app->getUser()->checkPermission('wishlist-manageListTypes')) {
            $nav['subnav']['listTypes'] = [
                'label' => Craft::t('wishlist', 'List Types'),
                'url' => 'wishlist/list-types',
            ];
        }

        if (Craft::$app->getUser()->getIsAdmin() && Craft::$app->getConfig()->getGeneral()->allowAdminChanges) {
            $nav['subnav']['settings'] = [
                'label' => Craft::t('wishlist', 'Settings'),
                'url' => 'wishlist/settings',
            ];
        }

        return $nav;
    }


    // Protected Methods
    // =========================================================================

    protected function createSettingsModel(): Settings
    {
        return new Settings();
    }


    // Private Methods
    // =========================================================================

    private function _registerCpRoutes(): void
    {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, function(RegisterUrlRulesEvent $event) {
            // User edit screen
            $userScreenRules = $this->_supportsUserEditScreens() ? [
                'myaccount/wishlist' => 'wishlist/users/index',
                'users/<userId:\d+>/wishlist' => 'wishlist/users/index',
            ] : [];

            $event->rules = array_merge($event->rules, $userScreenRules, [
                'wishlist' => 'wishlist/lists/index',
                'wishlist/lists' => 'wishlist/lists/index',

                'wishlist/lists/<listTypeHandle:{handle}>' => 'wishlist/lists/index',
                'wishlist/lists/<listTypeHandle:{handle}>/new' => 'wishlist/lists/edit-list',
                'wishlist/lists/<listTypeHandle:{handle}>/<listId:\d+>' => 'wishlist/lists/edit-list',
                'wishlist/lists/<listTypeHandle:{handle}>/<listId:\d+>/items/new' => 'wishlist/items/edit-item',
                'wishlist/lists/<listTypeHandle:{handle}>/<listId:\d+>/items/<itemId:\d+>' => 'wishlist/items/edit-item',

                'wishlist/list-types' => 'wishlist/list-types/list-type-index',
                'wishlist/list-types/<listTypeId:\d+>' => 'wishlist/list-types/edit-list-type',
                'wishlist/list-types/new' => 'wishlist/list-types/edit-list-type',

                'wishlist/settings' => 'wishlist/settings/index',
                'wishlist/settings/general' => 'wishlist/settings/index',
            ]);
        });
    }

    private function _registerEmailMessages(): void
    {
        Event::on(SystemMessages::class, SystemMessages::EVENT_REGISTER_MESSAGES, function(RegisterEmailMessagesEvent $event) {
            $event->messages[] = [
                'key' => 'wishlist_share_list',
                'heading' => Craft::t('wishlist', 'wishlist_share_list_heading'),
                'subject' => Craft::t('wishlist', 'wishlist_share_list_subject'),
                'body' => Craft::t('wishlist', 'wishlist_share_list_body'),
            ];
        });
    }

    private function _registerPermissions(): void
    {
        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, function(RegisterUserPermissionsEvent $event) {
            $listTypes = Wishlist::$plugin->getListTypes()->getAllListTypes();

            $listTypePermissions = [];

            foreach ($listTypes as $listType) {
                $suffix = ':' . $listType->uid;
                $listTypePermissions['wishlist-manageListType' . $suffix] = ['label' => Craft::t('wishlist', 'Manage “{type}” lists', ['type' => $listType->name])];
                $listTypePermissions['wishlist-manageOthersListType' . $suffix] = ['label' => Craft::t('wishlist', 'Manage other users’ “{type}” lists', ['type' => $listType->name])];
            }

            $event->permissions[] = [
                'heading' => Craft::t('wishlist', 'Wishlist'),
                'permissions' => [
                    'wishlist-manageListTypes' => ['label' => Craft::t('wishlist', 'Manage list types')],
                    'wishlist-manageLists' => ['label' => Craft::t('wishlist', 'Manage lists'), 'nested' => $listTypePermissions],
                ],
            ];
        });
    }

    private function _registerVariables(): void
    {
        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, function(Event $event) {
            $event->sender->set('wishlist', WishlistVariable::class);
        });
    }

    private function _registerElementEventListeners(): void
    {
        Event::on(Elements::class, Elements::EVENT_AFTER_MERGE_ELEMENTS, fn($event) => $this->getItems()->handleAfterMergeElements($event));
    }

    private function _registerElementTypes(): void
    {
        Event::on(Elements::class, Elements::EVENT_REGISTER_ELEMENT_TYPES, function(RegisterComponentTypesEvent $event) {
            $event->types[] = ListElement::class;
            $event->types[] = Item::class;
        });
    }

    private function _registerFeedMeSupport(): void
    {
        if (!class_exists(FeedMeElements::class)) {
            return;
        }

        Event::on(FeedMeElements::class, FeedMeElements::EVENT_REGISTER_FEED_ME_ELEMENTS, function(RegisterFeedMeElementsEvent $event) {
            $event->elements[] = FeedMeWishlistList::class;
            $event->elements[] = FeedMeWishlistItem::class;
        });
    }

    private function _registerProjectConfigEventHandlers(): void
    {
        $projectConfigService = Craft::$app->getProjectConfig();

        $listTypeService = $this->getListTypes();
        $projectConfigService->onAdd(ListTypes::CONFIG_LISTTYPES_KEY . '.{uid}', [$listTypeService, 'handleChangedListType'])
            ->onUpdate(ListTypes::CONFIG_LISTTYPES_KEY . '.{uid}', [$listTypeService, 'handleChangedListType'])
            ->onRemove(ListTypes::CONFIG_LISTTYPES_KEY . '.{uid}', [$listTypeService, 'handleDeletedListType']);

        Event::on(Fields::class, Fields::EVENT_AFTER_DELETE_FIELD, [$listTypeService, 'pruneDeletedField']);

        Event::on(ProjectConfig::class, ProjectConfig::EVENT_REBUILD, function(RebuildConfigEvent $event): void {
            $event->config['wishlist'] = ProjectConfigData::rebuildProjectConfig();
        });
    }

    private function _registerGarbageCollection(): void
    {
        Event::on(Gc::class, Gc::EVENT_RUN, function() {
            // Delete lists that meet the purge settings
            Wishlist::$plugin->getLists()->purgeInactiveLists();

            // Hard-deleting a list (or deleting its list type) cascades away the list and item records, but not their
            // element rows. Clean those up after the purge, so lists it just removed are included.
            $gc = Craft::$app->getGc();
            $gc->deletePartialElements(ListElement::class, '{{%wishlist_lists}}', 'id');
            $gc->deletePartialElements(Item::class, '{{%wishlist_items}}', 'id');
        });
    }

    private function _registerSiteEventListeners(): void
    {
        Event::on(Sites::class, Sites::EVENT_BEFORE_DELETE_SITE, function(DeleteSiteEvent $event) {
            $this->getItems()->handleBeforeDeleteSite($event);
        });

        Event::on(Sites::class, Sites::EVENT_AFTER_DELETE_SITE, function(DeleteSiteEvent $event) {
            $this->getItems()->handleAfterDeleteSite($event);
        });
    }

    private function _registerSessionEventListeners(): void
    {
        if (!Craft::$app->getRequest()->getIsConsoleRequest()) {
            Event::on(User::class, User::EVENT_AFTER_LOGIN, [$this->getLists(), 'loginHandler']);
        }
    }

    private function _registerResaveCommand(): void
    {
        if (!Craft::$app instanceof ConsoleApplication) {
            return;
        }

        Event::on(ResaveController::class, ConsoleController::EVENT_DEFINE_ACTIONS, function(DefineConsoleActionsEvent $event) {
            $event->actions['wishlist-items'] = [
                'action' => function(): int {
                    $controller = Craft::$app->controller;

                    $criteria = [];

                    if ($controller->listId !== null) {
                        $criteria['listId'] = explode(',', $controller->listId);
                    }

                    return $controller->resaveElements(Item::class, $criteria);
                },
                'options' => ['listId'],
                'helpSummary' => 'Re-saves Wishlist items.',
                'optionsHelp' => [
                    'type' => 'The list type ID of the items to resave.',
                ],
            ];

            $event->actions['wishlist-lists'] = [
                'action' => function(): int {
                    $controller = Craft::$app->controller;

                    return $controller->resaveElements(ListElement::class);
                },
                'helpSummary' => 'Re-saves Wishlist lists.',
            ];
        });
    }

    private function _registerGraphQl(): void
    {
        Event::on(Gql::class, Gql::EVENT_REGISTER_GQL_TYPES, function(RegisterGqlTypesEvent $event) {
            $event->types[] = ListInterface::class;
            $event->types[] = ItemInterface::class;
        });

        Event::on(Gql::class, Gql::EVENT_REGISTER_GQL_QUERIES, function(RegisterGqlQueriesEvent $event) {
            foreach (ListQuery::getQueries() as $key => $value) {
                $event->queries[$key] = $value;
            }

            foreach (ItemQuery::getQueries() as $key => $value) {
                $event->queries[$key] = $value;
            }
        });

        Event::on(Gql::class, Gql::EVENT_REGISTER_GQL_SCHEMA_COMPONENTS, function(RegisterGqlSchemaComponentsEvent $event) {
            $listTypes = Wishlist::$plugin->getListTypes()->getAllListTypes();

            if (!empty($listTypes)) {
                $label = Craft::t('wishlist', 'Wishlist');
                $event->queries[$label]['wishlistListTypes.all:read'] = ['label' => Craft::t('wishlist', 'View all wishlists')];

                foreach ($listTypes as $listType) {
                    $suffix = 'wishlistListTypes.' . $listType->uid;

                    $event->queries[$label][$suffix . ':read'] = [
                        'label' => Craft::t('wishlist', 'View wishlist type - {listType}', ['listType' => Craft::t('site', $listType->name)]),
                    ];
                }
            }
        });
    }

    private function _registerTemplateHooks(): void
    {
        if ($this->getSettings()->showListInfoTab && $this->_supportsUserEditScreens()) {
            // Add Wishlist info to user edit screen
            Event::on(UsersController::class, UsersController::EVENT_DEFINE_EDIT_SCREENS, function(DefineEditUserScreensEvent $event) {
                if (Wishlist::$plugin->getListTypes()->getEditableListTypeIds()) {
                    $event->screens[WishlistUsersController::SCREEN_WISHLIST] = ['label' => Craft::t('wishlist', 'Wishlist')];
                }
            });
        }
    }

    private function _supportsUserEditScreens(): bool
    {
        // User edit screens (and the `EditUserTrait` our controller uses) were added in Craft 5.1, so the Wishlist
        // tab isn't available on Craft 5.0
        return defined(UsersController::class . '::EVENT_DEFINE_EDIT_SCREENS');
    }

    private function _registerWidgets(): void
    {
        Event::on(Dashboard::class, Dashboard::EVENT_REGISTER_WIDGET_TYPES, function(RegisterComponentTypesEvent $event) {
            $event->types[] = Usage::class;
            $event->types[] = MostSaved::class;
        });
    }

    private function _registerElementMetadata(): void
    {
        // Show how many lists an element is saved to in its edit screen sidebar
        Event::on(Element::class, Element::EVENT_DEFINE_METADATA, function(DefineMetadataEvent $event) {
            $element = $event->sender;

            // Limit this to element types that have been saved to a list, so unrelated elements don't show a zero count
            if (!$element->id || !in_array($element::class, $this->getStats()->getSavedElementTypes(), true)) {
                return;
            }

            $listTypeIds = $this->getListTypes()->getEditableListTypeIds();

            if (!$listTypeIds) {
                return;
            }

            $label = Craft::t('wishlist', '{pluginName} Saves', ['pluginName' => $this->getPluginName()]);

            $event->metadata[$label] = function() use ($element, $listTypeIds) {
                $count = $this->getStats()->getSaveCount($element, ['listTypeId' => $listTypeIds]);

                return Craft::$app->getFormatter()->asInteger($count);
            };
        });
    }

    private function _registerFieldLayoutListener(): void
    {
        Event::on(FieldLayout::class, FieldLayout::EVENT_DEFINE_NATIVE_FIELDS, function(DefineFieldLayoutFieldsEvent $event): void {
            $fieldLayout = $event->sender;

            if ($fieldLayout->type == Item::class) {
                $event->fields[] = OptionsField::class;
            }
        });
    }

}
