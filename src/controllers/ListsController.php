<?php
namespace verbb\wishlist\controllers;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\ListElement;
use verbb\wishlist\errors\ItemError;
use verbb\wishlist\errors\ListError;
use verbb\wishlist\events\AddLineItemEvent;
use verbb\wishlist\events\AddToCartEvent;
use verbb\wishlist\helpers\LineItemHelper;
use verbb\wishlist\models\Settings;

use Craft;
use craft\base\ElementInterface;
use craft\behaviors\EventBehavior;
use craft\elements\Asset;
use craft\elements\Entry;
use craft\elements\User;
use craft\elements\db\ElementQuery;
use craft\enums\CmsEdition;
use craft\errors\InvalidElementException;
use craft\events\PopulateElementEvent;
use craft\fields\data\MultiOptionsFieldData;
use craft\fields\data\OptionData;
use craft\helpers\App;
use craft\helpers\ArrayHelper;
use craft\helpers\Json;
use craft\helpers\Template;
use craft\helpers\UrlHelper;
use craft\mail\Message;
use craft\web\View;

use craft\commerce\Plugin as Commerce;
use craft\commerce\base\Purchasable;
use craft\commerce\models\LineItem;

use yii\base\Exception;
use yii\helpers\Markdown;
use yii\validators\EmailValidator;
use yii\web\HttpException;
use yii\web\Response;
use yii\web\TooManyRequestsHttpException;

use DateTimeInterface;
use Stringable;
use Throwable;

use Money\Money;

class ListsController extends BaseController
{
    // Constants
    // =========================================================================

    public const EVENT_BEFORE_ADD_TO_CART = 'beforeAddToCart';
    public const EVENT_AFTER_ADD_TO_CART = 'afterAddToCart';
    public const EVENT_BEFORE_ADD_LINE_ITEM = 'beforeAddLineItem';
    public const EVENT_AFTER_ADD_LINE_ITEM = 'afterAddLineItem';

    private const SHARE_EMAIL_RECIPIENT_LIMIT = 10;
    private const SHARE_EMAIL_RATE_LIMIT = 5;
    private const SHARE_EMAIL_RATE_WINDOW = 900;
    private const SHARE_EMAIL_CACHE_PREFIX = 'wishlist.share-email.';
    private const SHARE_EMAIL_MUTEX_PREFIX = 'wishlist.share-email-lock.';
    private const CART_MUTEX_TIMEOUT = 5;


    // Properties
    // =========================================================================

    public static ?Commerce $commercePlugin = null;

    protected array|bool|int $allowAnonymous = ['create', 'delete', 'clear', 'update', 'update-items', 'add-to-cart', 'share-by-email'];


    // Public Methods
    // =========================================================================

    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        if ($action->id === 'share-by-email') {
            $this->requirePostRequest();
        }

        $settings = Wishlist::$plugin->getSettings();
        $postOnlyActions = ['create', 'update', 'update-items', 'delete', 'clear', 'add-to-cart'];

        if (in_array($action->id, $postOnlyActions, true)) {
            if (!$settings->allowGetListActions) {
                $this->requirePostRequest();
            } elseif ($this->request->getIsGet()) {
                // Deprecated in 3.0.22.
                Craft::$app->getDeprecator()->log(
                    'wishlist.listActions.get',
                    'GET requests for front-end Wishlist list actions have been deprecated and will be removed in Wishlist 4. Submit these actions with POST instead.',
                );
            }
        }

        return true;
    }

    public function init(): void
    {
        parent::init();

        self::$commercePlugin = Craft::$app->getPlugins()->getPlugin('commerce');
    }

    public function actionIndex(): Response
    {
        $this->requireCpRequest();
        $this->requirePermission('accessPlugin-wishlist');

        // Remove all inactive lists older than a certain date in config.
        Wishlist::$plugin->getLists()->purgeInactiveLists();

        // Until the first list exists, the page explains where lists come from instead of showing an empty index.
        $hasLists = ListElement::find()
            ->status(null)
            ->trashed(null)
            ->site('*')
            ->exists();

        if (!$hasLists) {
            return $this->renderTemplate('wishlist/lists/_first-run', [
                'listTypes' => Wishlist::$plugin->getListTypes()->getEditableListTypes(),
            ]);
        }

        return $this->renderTemplate('wishlist/lists/index');
    }

    public function actionEditList(string $listTypeHandle, ?int $listId = null, ?ListElement $list = null): Response
    {
        $this->requireCpRequest();

        $listType = null;

        $variables = [
            'listTypeHandle' => $listTypeHandle,
            'listId' => $listId,
            'list' => $list,
        ];

        // Make sure a correct list type handle was passed, so we can check permissions
        if ($listTypeHandle) {
            $listType = Wishlist::$plugin->getListTypes()->getListTypeByHandle($listTypeHandle);
        }

        if (!$listType) {
            throw new Exception('The list type was not found.');
        }

        $this->requirePermission('wishlist-manageListType:' . $listType->uid);

        $variables['listType'] = $listType;

        $this->_prepareVariableArray($variables);

        if (!empty($variables['list']->id)) {
            $variables['title'] = $variables['list']->title;
        } else {
            $variables['title'] = Craft::t('wishlist', 'Create a new list');
        }

        // Can't just use the entry's getCpEditUrl() because that might include the site handle when we don't want it
        $variables['baseCpEditUrl'] = 'wishlist/lists/' . $variables['listTypeHandle'] . '/{id}';

        // Set the "Continue Editing" URL
        $variables['continueEditingUrl'] = $variables['baseCpEditUrl'];

        return $this->renderTemplate('wishlist/lists/_edit', $variables);
    }

    public function actionDeleteList(): ?Response
    {
        $this->requireCpRequest();
        $this->requirePostRequest();

        $session = Craft::$app->getSession();

        $listId = $this->request->getRequiredParam('listId');
        $list = ListElement::find()->id($listId)->status(null)->one();

        if (!$list) {
            throw new Exception(Craft::t('wishlist', 'No list exists with the ID “{id}”.', ['id' => $listId]));
        }

        $this->enforceListPermissions($list);

        if (!Craft::$app->getElements()->deleteElement($list)) {
            if ($this->request->getAcceptsJson()) {
                return $this->asJson(['success' => false]);
            }

            $session->setError(Craft::t('wishlist', 'Couldn’t delete list.'));

            Craft::$app->getUrlManager()->setRouteParams([
                'list' => $list,
            ]);

            return null;
        }

        if ($this->request->getAcceptsJson()) {
            return $this->asJson(['success' => true]);
        }

        $session->setNotice(Craft::t('wishlist', 'List deleted.'));

        return $this->redirectToPostedUrl($list);
    }

    public function actionSaveList(): ?Response
    {
        $this->requireCpRequest();
        $this->requirePostRequest();

        $list = $this->_setListFromPost();

        $this->enforceListPermissions($list);

        if ($list->id && $this->request->getBodyParam('saveAsNew')) {
            $savedList = $this->_duplicateListWithChanges($list);
        } else {
            $savedList = Wishlist::$plugin->getLists()->saveElement($list) ? $list : null;
        }

        if (!$savedList) {
            if ($this->request->getAcceptsJson()) {
                return $this->asJson([
                    'success' => false,
                    'errors' => $list->getErrors(),
                ]);
            }

            Craft::$app->getSession()->setError(Craft::t('wishlist', 'Couldn’t save list.'));

            // Send the category back to the template
            Craft::$app->getUrlManager()->setRouteParams([
                'list' => $list,
            ]);

            return null;
        }

        if ($this->request->getAcceptsJson()) {
            return $this->asJson([
                'success' => true,
                'id' => $savedList->id,
                'title' => $savedList->title,
                'status' => $savedList->getStatus(),
                'url' => $savedList->getUrl(),
                'cpEditUrl' => $savedList->getCpEditUrl(),
            ]);
        }

        Craft::$app->getSession()->setNotice(Craft::t('app', 'List saved.'));

        return $this->redirectToPostedUrl($savedList);
    }


    // Front-end Methods
    // =========================================================================

    public function actionCreate(): ?Response
    {
        if ($this->request->getParam('listId')) {
            throw new HttpException(400, Craft::t('wishlist', 'An existing list cannot be created again.'));
        }

        $list = $this->_setListFromPost(false);
        $list->enabled = true;

        // Check if we're allowed to manage lists
        $this->enforceEnabledList($list);
        $this->enforceListPermissions($list);

        return $this->runGuestStorageAction(function() use ($list) {
            if (!$this->saveListWithGuestLimits($list)) {
                $error = new ListError('Unable to save list.', ['list' => $list]);

                return $this->returnError($error->message, $error->params);
            }

            return $this->returnSuccess('List saved.', [
                'id' => $list->id,
                'reference' => $list->reference,
                'title' => $list->title,
                'status' => $list->getStatus(),
                'url' => $list->getUrl(),
                'cpEditUrl' => $list->getCpEditUrl(),
            ], $list);
        }, $list->sessionId);
    }

    public function actionUpdate(): ?Response
    {
        $listId = $this->request->getParam('listId');

        if (!$listId) {
            return $this->returnError('List ID must be provided.');
        }

        $list = $this->_setListFromPost(false, true);

        // Check if we're allowed to manage lists
        $this->enforceEnabledList($list);
        $this->enforceListPermissions($list);

        // Only owners (or users with manage-others permission) can update lists
        if (!Wishlist::$plugin->getLists()->canModifyListContent($list)) {
            throw new Exception(Craft::t('wishlist', 'You can only update your own list.'));
        }

        if (!Wishlist::$plugin->getLists()->saveElement($list)) {
            return $this->returnError('Unable to update list.', ['list' => $list]);
        }

        return $this->returnSuccess('List updated.', [], $list);
    }

    public function actionUpdateItems(): ?Response
    {
        $listId = $this->request->getParam('listId');

        if (!$listId) {
            return $this->returnError('List ID must be provided.');
        }

        $list = Wishlist::$plugin->getLists()->getListById($listId);

        if (!$list) {
            throw new Exception(Craft::t('wishlist', 'No list with the ID “{id}”', ['id' => $listId]));
        }

        // Check if we're allowed to manage lists
        $this->enforceEnabledList($list);
        $this->enforceListPermissions($list);

        // Only owners (or users with manage-others permission) can update lists
        if (!Wishlist::$plugin->getLists()->canModifyListContent($list)) {
            throw new Exception(Craft::t('wishlist', 'You can only update your own list.'));
        }

        $variables = [];
        $errors = [];

        if ($items = $this->request->getParam('items')) {
            $listItems = [];

            foreach (array_keys($items) as $itemId) {
                $item = Wishlist::$plugin->getItems()->getItemById($itemId);

                if (!$item || $item->listId !== $list->id) {
                    throw new HttpException(404, Craft::t('wishlist', 'Unable to find item in list.'));
                }

                $listItems[$itemId] = $item;
            }

            foreach ($listItems as $itemId => $item) {
                $removeItem = $this->request->getParam("items.{$itemId}.remove");
                $fields = $this->request->getParam("items.{$itemId}.fields", []);

                $item->setFieldValues($fields);

                if ($removeItem) {
                    if (!Craft::$app->getElements()->deleteElement($item)) {
                        $errors[$itemId] = new ItemError('Unable to delete item from list.', ['item' => $item]);
                    }
                } elseif (!Wishlist::$plugin->getItems()->saveElement($item)) {
                    $errors[$itemId] = new ItemError('Unable to update item in list.', ['item' => $item]);
                }

                $variables['items'][] = $item;
            }
        }

        if ($errors) {
            foreach ($errors as $itemError) {
                return $this->returnError($itemError->message, $itemError->params);
            }
        }

        return $this->returnSuccess('List items updated.', $variables, $list);
    }

    public function actionDelete(): ?Response
    {
        $listId = $this->request->getRequiredParam('listId');

        $list = ListElement::find()->id($listId)->status(null)->one();

        if (!$list) {
            throw new Exception(Craft::t('wishlist', 'No list exists with the ID “{id}”.', ['id' => $listId]));
        }

        // Check if we're allowed to manage lists
        $this->enforceEnabledList($list);
        $this->enforceListPermissions($list);

        // Only owners (or users with manage-others permission) can delete lists
        if (!Wishlist::$plugin->getLists()->canModifyListContent($list)) {
            throw new Exception(Craft::t('wishlist', 'You can only delete your own list.'));
        }

        if (!Craft::$app->getElements()->deleteElement($list)) {
            $error = new ListError('Unable to delete list.', ['list' => $list]);

            return $this->returnError($error->message, $error->params);
        }

        return $this->returnSuccess('List deleted.', [], $list);
    }

    public function actionClear(): ?Response
    {
        $listId = $this->request->getRequiredParam('listId');

        $list = ListElement::find()->id($listId)->status(null)->one();

        if (!$list) {
            throw new Exception(Craft::t('wishlist', 'No list exists with the ID “{id}”.', ['id' => $listId]));
        }

        // Check if we're allowed to manage lists
        $this->enforceEnabledList($list);
        $this->enforceListPermissions($list);

        // Only owners (or users with manage-others permission) can clear lists
        if (!Wishlist::$plugin->getLists()->canModifyListContent($list)) {
            throw new Exception(Craft::t('wishlist', 'You can only clear your own list.'));
        }

        if (!Wishlist::$plugin->getItems()->deleteItemsForList($listId)) {
            $error = new ListError('Unable to clear list.', ['list' => $list]);

            return $this->returnError($error->message, $error->params);
        }

        return $this->returnSuccess('List cleared.', [], $list);
    }

    public function actionAddToCart(): ?Response
    {
        if (!self::$commercePlugin) {
            return null;
        }

        $listId = $this->request->getParam('listId');

        // A list that hasn't been saved yet has no ID, so forms and `list.getAddToCartUrl()` send a blank one or none
        if (!$listId) {
            return $this->returnError('List ID must be provided.');
        }

        // Include disabled lists, so `enforceEnabledList()` decides whether they can be used
        $list = ListElement::find()->id($listId)->status(null)->one();

        if (!$list) {
            $message = Craft::t('wishlist', 'No list exists with the ID “{id}”.', ['id' => $listId]);

            Wishlist::error($message);

            return $this->returnError($message);
        }

        // Check if we're allowed to manage lists
        $this->enforceEnabledList($list);
        $this->enforceListPermissions($list, false);

        $canModifyList = Wishlist::$plugin->getLists()->canModifyListContent($list);
        $reference = $this->request->getParam('reference');

        // Only the list's owner or manager can use a disabled list. Shared-list visitors still only reach enabled lists.
        if (!$canModifyList && !$list->enabled) {
            $message = Craft::t('wishlist', 'No list exists with the ID “{id}”.', ['id' => $listId]);

            Wishlist::error($message);

            return $this->returnError($message);
        }

        if (!$canModifyList && !Wishlist::$plugin->getLists()->hasMatchingReference($list, $reference)) {
            throw new HttpException(403, Craft::t('wishlist', 'A valid shared-list reference is required.'));
        }

        $populateListFieldOptions = $this->request->getParam('populateListFieldOptions');
        $populateItemFieldOptions = $this->request->getParam('populateItemFieldOptions');

        // Check to see if we want to add all the items in the list, or just specific ones
        $addingPurchasables = $this->request->getParam('purchasables');

        if (!$canModifyList && ($populateListFieldOptions || $populateItemFieldOptions || $this->request->getParam('clearList') || $this->_hasRequestedItemRemoval($addingPurchasables))) {
            throw new HttpException(403, Craft::t('wishlist', 'Shared lists cannot be modified or used to populate private field values.'));
        }

        // Saving a cart deletes any line items that aren't on the copy being saved, so two requests at once can each drop what
        // the other added. Take the lock that Commerce's own cart action uses, before loading the cart. PHP's own session files
        // already make the second request wait, but sessions stored in the database or Redis don't.
        $cartMutexKey = $this->_getCartMutexKey();

        if ($cartMutexKey && !Craft::$app->getMutex()->acquire($cartMutexKey, self::CART_MUTEX_TIMEOUT)) {
            Wishlist::warning('Unable to get the cart lock within {timeout} seconds, so nothing from list {listId} was added to the cart.', [
                'timeout' => self::CART_MUTEX_TIMEOUT,
                'listId' => $list->id,
            ]);

            return $this->returnError('Unable to add items to cart.', [
                'list' => $list,
            ]);
        }

        // A read replica may not have what the previous request saved yet. Craft already does this for POST requests.
        Craft::$app->getDb()->enableReplicas = false;

        $cart = Commerce::getInstance()->getCarts()->getCart(true);
        $itemIdsToRemove = [];
        $lineItemKeys = [];
        $savedLineItems = [];

        // Fire a 'beforeAddToCart' event
        if ($this->hasEventHandlers(self::EVENT_BEFORE_ADD_TO_CART)) {
            $this->trigger(self::EVENT_BEFORE_ADD_TO_CART, new AddToCartEvent([
                'cart' => $cart,
                'list' => $list,
            ]));
        }

        foreach (ArrayHelper::index($list->getItems(), 'id') as $key => $item) {
            // Check if we're trying to add specific purchasables - default to adding all. Do this first, so the linked
            // elements of the other items aren't loaded.
            if ($addingPurchasables) {
                // If there's no supplied data for this item, don't add it to the cart
                $itemData = $this->request->getParam("purchasables.{$key}", '');

                if (!$itemData) {
                    continue;
                }
            }

            if (is_a($item->getElement(), Purchasable::class)) {
                $purchasable = $item->getElement();

                $note = $this->request->getParam("purchasables.{$key}.note", '');
                $options = $this->request->getParam("purchasables.{$key}.options") ?: [];
                $qty = (int)$this->request->getParam("purchasables.{$key}.qty", 1);

                // Check if we should populate using the List/Item custom fields
                if ($populateListFieldOptions) {
                    $options = array_merge($options, LineItemHelper::getFieldOptions($list));
                }

                if ($populateItemFieldOptions) {
                    $options = array_merge($options, LineItemHelper::getFieldOptions($item));
                }

                // Ignore zero value qty for multi-add forms https://github.com/craftcms/commerce/issues/330#issuecomment-384533139
                if ($qty > 0) {
                    // An item saved from another site can be for a product that isn't sold on the cart's site, and Commerce throws
                    // an exception for those. Skip it, so the rest of the list is still added. The empty key never matches a
                    // line item in the cart, so the item stays in the list.
                    if ($purchasable->siteId !== $cart->orderSiteId && !Commerce::getInstance()->getPurchasables()->getPurchasableById($purchasable->id, $cart->orderSiteId, $cart->getCustomer()?->id)) {
                        $lineItemKeys[$item->id] = '';

                        continue;
                    }

                    $lineItem = Commerce::getInstance()->getLineItems()->resolveLineItem($cart, $purchasable->id, $options);

                    // New line items already have a qty of one.
                    if ($lineItem->id) {
                        // The list can have the same purchasable more than once, and a line item already in the cart is
                        // loaded from the database each time. Reuse the first copy to keep the qty from earlier items.
                        $lineItem = $savedLineItems[$lineItem->id] ??= $lineItem;
                        $lineItem->qty += $qty;
                    } else {
                        $lineItem->qty = $qty;
                    }

                    $lineItem->note = $note;

                    // Fire a 'beforeAddLineItem' event
                    if ($this->hasEventHandlers(self::EVENT_BEFORE_ADD_LINE_ITEM)) {
                        $this->trigger(self::EVENT_BEFORE_ADD_LINE_ITEM, new AddLineItemEvent([
                            'cart' => $cart,
                            'list' => $list,
                            'item' => $item,
                            'lineItem' => $lineItem,
                        ]));
                    }

                    $cart->addLineItem($lineItem);

                    // Fire a 'afterAddLineItem' event
                    if ($this->hasEventHandlers(self::EVENT_AFTER_ADD_LINE_ITEM)) {
                        $this->trigger(self::EVENT_AFTER_ADD_LINE_ITEM, new AddLineItemEvent([
                            'cart' => $cart,
                            'list' => $list,
                            'item' => $item,
                            'lineItem' => $lineItem,
                        ]));
                    }

                    $lineItemKeys[$item->id] = $this->_getLineItemKey($lineItem);

                    // Should we remove it from the list?
                    $removeFromList = $this->request->getParam("purchasables.{$key}.removeFromList", false);

                    if ($removeFromList && $canModifyList) {
                        $itemIdsToRemove[] = $item->id;
                    }
                }
            }
        }

        if (!Craft::$app->getElements()->saveElement($cart, false)) {
            $this->_releaseCartLock($cartMutexKey);

            return $this->returnError('Unable to add items to cart.', [
                'list' => $list,
            ]);
        }

        // Commerce drops line items it won't accept, such as purchasables that are no longer available, when it
        // recalculates the cart. Keep those items in the list, as they never reached the cart.
        $cartLineItemKeys = [];

        foreach ($cart->getLineItems() as $lineItem) {
            $cartLineItemKeys[$this->_getLineItemKey($lineItem)] = true;
        }

        $droppedItemIds = array_keys(array_filter($lineItemKeys, fn(string $key) => !isset($cartLineItemKeys[$key])));
        $itemIdsToRemove = array_diff($itemIdsToRemove, $droppedItemIds);

        foreach ($itemIdsToRemove as $itemId) {
            Craft::$app->getElements()->deleteElementById($itemId);
        }

        // Fire a 'afterAddToCart' event
        if ($this->hasEventHandlers(self::EVENT_AFTER_ADD_TO_CART)) {
            $this->trigger(self::EVENT_AFTER_ADD_TO_CART, new AddToCartEvent([
                'cart' => $cart,
                'list' => $list,
            ]));
        }

        // Should we remove all items from the list after adding?
        if ($canModifyList && $this->request->getParam('clearList')) {
            Wishlist::$plugin->getItems()->deleteItemsForList($listId, null, $droppedItemIds);
        }

        // Hold the lock until here, so pressing the same button twice finds the removed items gone the second time
        $this->_releaseCartLock($cartMutexKey);

        return $this->returnSuccess('Items added to cart.', [], $list);
    }

    public function actionShareByEmail(): ?Response
    {
        /* @var Settings $settings */
        $settings = Wishlist::$plugin->getSettings();

        $listId = $this->request->getRequiredParam('listId');

        // Include disabled lists, so `enforceEnabledList()` decides whether they can be shared
        $list = ListElement::find()->id($listId)->status(null)->one();

        if (!$list) {
            $message = Craft::t('wishlist', 'No list exists with the ID “{id}”.', ['id' => $listId]);

            Wishlist::error($message);

            return $this->returnError($message);
        }

        // Check if we're allowed to manage lists
        $this->enforceEnabledList($list);
        $this->enforceListPermissions($list);

        $sender = $this->_createShareUser($this->request->getRequiredParam('sender'));
        $recipient = $this->_createShareUser($this->request->getRequiredParam('recipient'));

        if (!$sender || !$recipient) {
            $message = Craft::t('wishlist', 'You must supply a sender and recipient with valid names and email addresses.');

            Wishlist::error($message);

            return $this->returnError($message);
        }

        $recipients = $this->_normalizeShareEmailRecipients(
            $recipient,
            $this->request->getParam('cc'),
            $this->request->getParam('bcc'),
        );

        if ($recipients === null) {
            $message = Craft::t('wishlist', 'All CC and BCC recipients must be valid email addresses.');

            Wishlist::error($message);

            return $this->returnError($message);
        }

        if ($recipients['count'] > self::SHARE_EMAIL_RECIPIENT_LIMIT) {
            $message = Craft::t('wishlist', 'A maximum of {limit} recipients is allowed.', [
                'limit' => self::SHARE_EMAIL_RECIPIENT_LIMIT,
            ]);

            Wishlist::error($message);

            return $this->returnError($message);
        }

        if ($retryAfter = $this->_consumeShareEmailRateLimits($list)) {
            Craft::$app->getResponse()->getHeaders()->set('Retry-After', (string)$retryAfter);

            throw new TooManyRequestsHttpException(Craft::t('wishlist', 'Too many share emails. Please try again later.'));
        }

        $variables = [
            'list' => $list,
            'sender' => $sender,
            'recipient' => $recipient,
            'fields' => $this->request->getParam('fields'),
            'shareUrl' => UrlHelper::siteUrl('wishlist', ['id' => $list->reference]),
        ];

        try {
            $mail = $this->_renderEmail('wishlist_share_list', $variables)
                ->setTo($recipient);

            if ($recipients['cc']) {
                $mail->setCc($recipients['cc']);
            }

            if ($recipients['bcc']) {
                $mail->setBcc($recipients['bcc']);
            }

            if ($settings->attachPdfToEmail) {
                // Email attachments must remain PDFs even when the request contains format=plain.
                $pdf = Wishlist::$plugin->getPdf()->renderPdf($list, null, 'pdf');

                $filenameFormat = Wishlist::$plugin->getSettings()->pdfFilenameFormat;
                $filename = $this->getView()->renderObjectTemplate($filenameFormat, $list);

                // The mailer encodes the whole PDF in memory
                App::maxPowerCaptain();

                // Attach the PDF itself rather than a file, so there's nothing to delete once the email is sent
                $mail->attachContent($pdf, ['fileName' => $filename . '.pdf', 'contentType' => 'application/pdf']);
            }

            // Craft logs transport errors and returns `false`, rather than letting the exception through
            if (!$mail->send()) {
                throw new Exception(Craft::t('wishlist', 'The email couldn’t be sent'));
            }

            $message = Craft::t('wishlist', 'Sent list share notification to {email}.', ['email' => $recipient->email]);

            Wishlist::info($message);

            return $this->returnSuccess($message);
        } catch (Throwable $e) {
            if ($e instanceof TooManyRequestsHttpException || ($e instanceof HttpException && $e->statusCode === 413)) {
                throw $e;
            }

            $message = Craft::t('wishlist', 'Failed to send list share to {email} - {error}.', [
                'email' => $recipient->email,
                'error' => $e->getMessage(),
            ]);

            Wishlist::error($message);

            return $this->returnError($message);
        }
    }

    public function actionDuplicateList(): ?Response
    {
        $this->requirePostRequest();

        $list = null;
        $listId = $this->request->getParam('listId');
        $reference = $this->request->getParam('reference');

        if (!$listId && !$reference) {
            $message = Craft::t('wishlist', 'Must provide either “listId” or “reference”.');

            Wishlist::error($message);

            return $this->returnError($message);
        }

        if ($listId) {
            // Include disabled lists, so `enforceEnabledList()` decides whether they can be duplicated
            $list = ListElement::find()->id($listId)->status(null)->one();
        }

        if ($reference) {
            $list = ListElement::find()->reference($reference)->one();
        }

        if (!$list) {
            $message = Craft::t('wishlist', 'No list exists with the ID “{id}”.', ['id' => $listId]);

            Wishlist::error($message);

            return $this->returnError($message);
        }

        // Check if we're allowed to manage lists
        $this->enforceEnabledList($list);
        $this->enforceListPermissions($list);

        $currentUser = Craft::$app->getUser()->getIdentity();

        if (!$currentUser) {
            $message = Craft::t('wishlist', 'Only logged-in users can duplicate a list');

            Wishlist::error($message);

            return $this->returnError($message);
        }

        try {
            Craft::$app->getElements()->duplicateElement($list, [
                'userId' => $currentUser->id,
            ]);
        } catch (InvalidElementException $e) {
            // This can be the list, one of its items or something nested in either. There are no errors when a
            // `beforeSave` listener refused it without adding any.
            $errors = $e->element->getErrors();

            $message = $errors
                ? Craft::t('wishlist', 'Unable to duplicate list “{errors}”.', ['errors' => Json::encode($errors)])
                : Craft::t('wishlist', 'Unable to duplicate list.');

            // Craft's own message says which element it was, which is only useful in the log
            Wishlist::error($message . ' ' . $e->getMessage());

            return $this->returnError($message);
        }

        $message = Craft::t('wishlist', 'Wishlist duplicated.');

        Wishlist::info($message);

        return $this->returnSuccess($message);
    }


    // Private Methods
    // =========================================================================

    private function _createEmailValidator(): EmailValidator
    {
        // Allow domains such as `münchen.de` when the server can convert them, as Craft does for a user's own email. An
        // accented part before the `@` is still refused, because many mail servers can't deliver to it.
        return new EmailValidator([
            'enableIDN' => App::supportsIdn(),
            'enableLocalIDN' => false,
        ]);
    }

    private function _normalizeShareEmailRecipients(User $recipient, mixed $cc, mixed $bcc): ?array
    {
        $emailValidator = $this->_createEmailValidator();
        $seen = [strtolower((string)$recipient->email) => true];
        $recipients = [
            'cc' => [],
            'bcc' => [],
        ];

        foreach (['cc' => $cc, 'bcc' => $bcc] as $type => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            if (!is_string($value)) {
                return null;
            }

            foreach (explode(',', $value) as $email) {
                $email = trim($email);

                if ($email === '' || !$emailValidator->validate($email)) {
                    return null;
                }

                $normalizedEmail = strtolower($email);

                if (isset($seen[$normalizedEmail])) {
                    continue;
                }

                $seen[$normalizedEmail] = true;
                $recipients[$type][] = $email;
            }
        }

        $recipients['count'] = count($seen);

        return $recipients;
    }

    private function _consumeShareEmailRateLimits(ListElement $list): ?int
    {
        $currentUser = Craft::$app->getUser()->getIdentity();
        $clientIdentity = $currentUser ? 'user:' . $currentUser->id : 'ip:' . ($this->request->getUserIP() ?: 'unknown');
        $identities = [
            'client' => $clientIdentity,
            'list' => 'list:' . $list->id,
        ];
        $budgets = [];

        foreach ($identities as $name => $identity) {
            $identityHash = hash('sha256', $identity);
            $budgets[$name] = [
                'cacheKey' => self::SHARE_EMAIL_CACHE_PREFIX . $name . '.' . $identityHash,
                'mutexKey' => self::SHARE_EMAIL_MUTEX_PREFIX . $name . '.' . $identityHash,
            ];
        }

        ksort($budgets);

        $cache = Craft::$app->getCache();
        $mutex = Craft::$app->getMutex();
        $now = time();
        $acquiredLocks = [];
        $previousEntries = [];
        $writtenBudgets = [];

        try {
            foreach ($budgets as $budget) {
                if (!($mutex?->acquire($budget['mutexKey'], 3) ?? false)) {
                    return 1;
                }

                $acquiredLocks[] = $budget['mutexKey'];
            }

            $entries = [];
            $retryAfter = null;

            foreach ($budgets as $name => $budget) {
                $storedEntry = $cache->get($budget['cacheKey']);
                $isCurrentEntry = is_array($storedEntry) && isset($storedEntry['count'], $storedEntry['resetAt']) && (int)$storedEntry['resetAt'] > $now;
                $entry = $isCurrentEntry ? $storedEntry : [
                    'count' => 0,
                    'resetAt' => $now + self::SHARE_EMAIL_RATE_WINDOW,
                ];

                if ((int)$entry['count'] >= self::SHARE_EMAIL_RATE_LIMIT) {
                    $retryAfter = max($retryAfter ?? 1, (int)$entry['resetAt'] - $now);
                }

                $previousEntries[$name] = $isCurrentEntry ? $storedEntry : false;
                $entry['count'] = (int)$entry['count'] + 1;
                $entries[$name] = $entry;
            }

            if ($retryAfter !== null) {
                return max(1, $retryAfter);
            }

            foreach ($budgets as $name => $budget) {
                $resetAt = max($now + 1, (int)$entries[$name]['resetAt']);

                if (!$cache->set($budget['cacheKey'], $entries[$name], max(1, $resetAt - $now))) {
                    $this->_restoreShareEmailRateLimits($budgets, $previousEntries, $writtenBudgets, $now);

                    return 1;
                }

                $writtenBudgets[] = $name;
            }

            foreach ($budgets as $name => $budget) {
                if ($cache->get($budget['cacheKey']) !== $entries[$name]) {
                    $this->_restoreShareEmailRateLimits($budgets, $previousEntries, $writtenBudgets, $now);

                    return 1;
                }
            }

            return null;
        } catch (Throwable) {
            try {
                $this->_restoreShareEmailRateLimits($budgets, $previousEntries, $writtenBudgets, $now);
            } catch (Throwable) {
                // The request remains blocked if cache recovery is unavailable.
            }

            return 1;
        } finally {
            foreach (array_reverse($acquiredLocks) as $mutexKey) {
                $mutex?->release($mutexKey);
            }
        }
    }

    private function _restoreShareEmailRateLimits(array $budgets, array $previousEntries, array $writtenBudgets, int $now): void
    {
        $cache = Craft::$app->getCache();

        foreach (array_reverse($writtenBudgets) as $name) {
            $cacheKey = $budgets[$name]['cacheKey'];
            $previousEntry = $previousEntries[$name];

            if ($previousEntry === false) {
                $cache->delete($cacheKey);

                continue;
            }

            $resetAt = max($now + 1, (int)$previousEntry['resetAt']);
            $cache->set($cacheKey, $previousEntry, max(1, $resetAt - $now));
        }
    }

    private function _createShareUser(mixed $attributes): ?User
    {
        if (!is_array($attributes)) {
            return null;
        }

        $values = [];

        foreach (['firstName', 'lastName', 'email'] as $attribute) {
            $value = $attributes[$attribute] ?? null;

            if (!is_scalar($value) || trim((string)$value) === '') {
                return null;
            }

            $values[$attribute] = trim((string)$value);
        }

        if (!$this->_createEmailValidator()->validate($values['email'])) {
            return null;
        }

        // Craft only derives `fullName` when a user is saved, and this one never is.
        $values['fullName'] = $values['firstName'] . ' ' . $values['lastName'];

        return new User($values);
    }

    private function _getHtmlEmailVariables(array $variables): array
    {
        foreach (['sender', 'recipient'] as $key) {
            if (($variables[$key] ?? null) instanceof User) {
                $variables[$key] = $this->_escapeEmailUser($variables[$key]);
            }
        }

        if (($variables['list'] ?? null) instanceof ListElement) {
            $variables['list'] = $this->_escapeEmailElement($variables['list']);
        }

        foreach (['fields', 'shareUrl'] as $key) {
            if (array_key_exists($key, $variables)) {
                $variables[$key] = $this->_escapeEmailMarkdownValue($variables[$key]);
            }
        }

        return $variables;
    }

    private function _escapeEmailUser(User $user): User
    {
        $escapedUser = clone $user;

        foreach (['username', 'email', 'firstName', 'lastName', 'fullName'] as $attribute) {
            if (is_string($user->$attribute)) {
                $escapedUser->$attribute = $this->_escapeEmailMarkdownValue($user->$attribute);
            }
        }

        if (is_string($user->friendlyName)) {
            $escapedUser->setFriendlyName($this->_escapeEmailMarkdownValue($user->friendlyName));
        }

        $escapedUser->setName($this->_escapeEmailMarkdownValue($user->name));

        return $escapedUser;
    }

    private function _escapeEmailElement(ElementInterface $element): ElementInterface
    {
        if ($element instanceof User) {
            return $this->_escapeEmailUser($element);
        }

        $escapedElement = clone $element;

        if (is_string($element->title)) {
            $escapedElement->title = $this->_escapeEmailMarkdownValue($element->title);
        }

        if ($element instanceof Asset && is_string($element->alt)) {
            $escapedElement->alt = $this->_escapeEmailMarkdownValue($element->alt);
        }

        // Nested entries have no section, and no authors of their own
        if ($element instanceof Entry && $element->sectionId) {
            $escapedElement->setAuthors(array_map(fn(User $author) => $this->_escapeEmailUser($author), $element->getAuthors()));
        }

        foreach ($element->getFieldLayout()?->getCustomFields() ?? [] as $field) {
            $escapedElement->setFieldValue($field->handle, $this->_escapeEmailMarkdownValue($element->getFieldValue($field->handle)));
        }

        return $escapedElement;
    }

    /**
     * Marks each Markdown character in a value with its placeholder, so the value stays plain text when the message is
     * processed as Markdown. The character itself is kept, so a message can still compare, split or search the value.
     * `_processEmailMarkdown()` takes the marks out again. Backslash escapes would only be removed from text that's
     * processed as Markdown, and would be left behind in HTML tags and attributes.
     */
    private function _escapeEmailMarkdownValue(mixed $value): mixed
    {
        if (is_string($value)) {
            $value = (string)preg_replace('/\R/u', ' ', $value);
            $placeholders = $this->_getEmailMarkdownPlaceholders();

            // A dot or hyphen inside a word means nothing to Markdown. Leaving those alone also means an email address in
            // angle brackets is still recognised and turned into a link.
            return (string)preg_replace_callback('/[\\\\`*_{}\[\]()#+!|~]|\.(?=\s|$)|(?<!\w)-|-(?!\w)/u', fn(array $match) => $placeholders[$match[0]] . $match[0], $value);
        }

        if (is_array($value)) {
            $escaped = [];

            foreach ($value as $key => $item) {
                if (is_string($key)) {
                    $key = $this->_escapeEmailMarkdownValue($key);
                }

                $escaped[$key] = $this->_escapeEmailMarkdownValue($item);
            }

            return $escaped;
        }

        if ($value instanceof OptionData) {
            // The field's own options are trusted, and need their real value to keep their label. Anything else stored
            // in the field was entered by someone.
            if (!$value->valid) {
                $value = clone $value;
                $value->value = $this->_escapeEmailMarkdownValue($value->value);
            }

            return $value;
        }

        if ($value instanceof MultiOptionsFieldData) {
            $escaped = clone $value;
            $escaped->exchangeArray(array_map(fn(mixed $option) => $this->_escapeEmailMarkdownValue($option), $value->getArrayCopy()));

            return $escaped;
        }

        if ($value instanceof ElementQuery) {
            // Escape related elements as they're loaded, so nothing is queried unless the message uses it. The behavior
            // carries over to the copy of the query that a template gets.
            $query = clone $value;
            $query->attachBehavior('wishlistEmail', new EventBehavior([
                ElementQuery::EVENT_AFTER_POPULATE_ELEMENT => function(PopulateElementEvent $event) {
                    $event->element = $this->_escapeEmailElement($event->element);
                },
            ]));

            return $query;
        }

        if ($value instanceof Stringable) {
            return $this->_escapeEmailMarkdownValue((string)$value);
        }

        if (is_object($value) && !$value instanceof DateTimeInterface && !$value instanceof Money) {
            return null;
        }

        return $value;
    }

    /**
     * Returns the characters with a meaning in Markdown, and the private use character that stands in for each.
     *
     * None of them have a meaning in HTML, so they're safe to put back after a value has been HTML-escaped.
     */
    private function _getEmailMarkdownPlaceholders(): array
    {
        $placeholders = [];

        foreach (str_split('\\`*_{}[]()#+-.!|~') as $index => $character) {
            $placeholders[$character] = mb_chr(0x10F700 + $index, 'UTF-8');
        }

        return $placeholders;
    }

    private function _processEmailMarkdown(string $body): string
    {
        $placeholders = $this->_getEmailMarkdownPlaceholders();
        $marks = [];

        foreach ($placeholders as $character => $placeholder) {
            // Only a mark that's still in front of its own character counts. A filter such as `slice` can leave one at the
            // end of a value, next to the message's own Markdown. `|e('url')` and `|e('html_attr')` encode them.
            $marks[$placeholder . $character] = $placeholder;
            $marks[$placeholder] = '';
            $marks[rawurlencode($placeholder)] = '';
            $marks[sprintf('&#x%X;', mb_ord($placeholder, 'UTF-8'))] = '';
        }

        return strtr(Markdown::process(strtr($body, $marks)), array_flip($placeholders));
    }

    private function _prepareVariableArray(array &$variables): void
    {
        // List related checks
        if (empty($variables['list'])) {
            if (!empty($variables['listId'])) {
                $variables['list'] = Craft::$app->getElements()->getElementById($variables['listId'], ListElement::class);

                if (!$variables['list']) {
                    throw new Exception('Missing list data.');
                }
            } else {
                $variables['list'] = new ListElement();
                $variables['list']->typeId = $variables['listType']->id;
            }
        }

        if (!empty($variables['listTypeHandle'])) {
            $variables['listType'] = Wishlist::$plugin->getListTypes()->getListTypeByHandle($variables['listTypeHandle']);
        } elseif (!empty($variables['listTypeHandleId'])) {
            $variables['listType'] = Wishlist::$plugin->getListTypes()->getListTypeById($variables['listTypeId']);
        }

        $listType = $variables['listType'];
        $list = $variables['list'];

        if ($list->id) {
            $this->enforceListPermissions($list);

            if ($list->typeId !== $listType->id) {
                throw new HttpException(404);
            }
        }

        $form = $listType->getFieldLayout()->createForm($list);
        $variables['tabs'] = $form->getTabMenu();
        $variables['fieldsHtml'] = $form->render();
    }

    private function _setListFromPost(bool $allowUserAssignment = true, bool $enforceEnabledState = false): ListElement
    {
        // Craft only reads field values from the request body, but the front end can also create and update lists from a
        // link. Move the link's values to the body, so they're handled in the same way as a form's.
        $linkFields = $this->request->getQueryParam('fields');

        if ($linkFields !== null && $this->request->getIsSiteRequest() && $this->request->getBodyParam('fields') === null) {
            $this->request->setBodyParams(array_merge($this->request->getBodyParams(), ['fields' => $linkFields]));
        }

        $listId = $this->request->getParam('listId');

        if ($listId) {
            $list = Wishlist::$plugin->getLists()->getListById($listId);

            if (!$list) {
                throw new Exception(Craft::t('wishlist', 'No list with the ID “{id}”', ['id' => $listId]));
            }

            $this->enforceListPermissions($list);

            if ($enforceEnabledState) {
                $this->enforceEnabledList($list);
            }
        } else {
            // Create the list for the posted type, so it takes that type's name as its default title
            $postedType = Wishlist::$plugin->getListTypes()->getListTypeById((int)$this->request->getParam('typeId'));
            $list = Wishlist::$plugin->getLists()->createList($postedType ? ['type' => $postedType] : []);
        }

        $typeId = (int)$this->request->getParam('typeId', $list->typeId);

        // The database would otherwise be the first thing to notice an unknown list type
        if (!Wishlist::$plugin->getListTypes()->getListTypeById($typeId)) {
            throw new HttpException(404, Craft::t('wishlist', 'Unable to find the requested list type.'));
        }

        if ($list->id && $typeId !== $list->typeId) {
            $this->_enforceListTypeChangePermission($list, $typeId);
        }

        $list->typeId = $typeId;
        $list->enabled = (bool)$this->request->getParam('enabled', $list->enabled);
        $list->title = $this->request->getParam('title', $list->title);

        if ($allowUserAssignment) {
            $userId = $this->request->getParam('userId');

            if ($userId) {
                $list->userId = is_array($userId) ? $userId[0] : $userId;
            }
        }

        $list->setFieldValuesFromRequest('fields');

        return $list;
    }

    private function _duplicateListWithChanges(ListElement $list): ?ListElement
    {
        $elementsService = Craft::$app->getElements();

        if (!$elementsService->canDuplicate($list)) {
            throw new HttpException(403);
        }

        // Duplicating doesn't check custom fields, so validate the list the same way as saving it
        if (!$list->validate()) {
            return null;
        }

        try {
            // Duplicating copies the items as well, and uses the list as it was posted
            return $elementsService->duplicateElement($list);
        } catch (InvalidElementException $e) {
            // Keep the errors on the original list, so its edit page is shown again with the changes
            $list->addErrors($e->element->getErrors());

            return null;
        }
    }

    private function _enforceListTypeChangePermission(ListElement $list, int $typeId): void
    {
        $targetType = Wishlist::$plugin->getListTypes()->getListTypeById($typeId);

        if (!$targetType) {
            throw new HttpException(404, Craft::t('wishlist', 'Unable to find the requested list type.'));
        }

        if ($this->request->getIsCpRequest()) {
            $this->requirePermission('wishlist-manageListType:' . $targetType->uid);

            return;
        }

        if (Wishlist::$plugin->getLists()->isListOwner($list) || Craft::$app->getUser()->getIsAdmin()) {
            return;
        }

        $currentUser = Craft::$app->getUser()->getIdentity();

        if (!$currentUser || !$currentUser->can('wishlist-manageOthersListType:' . $targetType->uid)) {
            throw new HttpException(403);
        }
    }

    private function _hasRequestedItemRemoval(mixed $purchasables): bool
    {
        if (!is_array($purchasables)) {
            return false;
        }

        foreach ($purchasables as $purchasable) {
            if (is_array($purchasable) && !empty($purchasable['removeFromList'])) {
                return true;
            }
        }

        return false;
    }

    private function _getLineItemKey(LineItem $lineItem): string
    {
        return $lineItem->purchasableId . ':' . $lineItem->getOptionsSignature();
    }

    private function _getCartMutexKey(): ?string
    {
        // The same name as Commerce uses, so its own cart and payment requests wait for this one as well
        $cartNumber = $this->request->getCookies()->getValue(Commerce::getInstance()->getCarts()->cartCookie['name']);

        // A visitor without a cart yet has nothing to protect
        if (!$cartNumber) {
            return null;
        }

        $mutexKey = 'order:' . $cartNumber;

        // When run from inside another action that has the lock, it can't be taken again and mustn't be released early
        return Craft::$app->getMutex()->isAcquired($mutexKey) ? null : $mutexKey;
    }

    private function _releaseCartLock(?string $mutexKey): void
    {
        if (!$mutexKey) {
            return;
        }

        try {
            Craft::$app->getMutex()->release($mutexKey);
        } catch (Throwable) {
            // The completed request must retain its result if lock cleanup is unavailable.
        }
    }

    private function _renderEmail(string $key, array $variables): Message
    {
        /* @var Settings $settings */
        $settings = Wishlist::$plugin->getSettings();

        $mailer = Craft::$app->getMailer();
        $language = Craft::$app->getRequest()->getIsSiteRequest() ? Craft::$app->language : Craft::$app->getSites()->getPrimarySite()->language;
        $systemMessage = Craft::$app->getSystemMessages()->getMessage($key, $language);

        $view = Craft::$app->getView();
        // Preserve system messages saved with the original Wishlist 3 default.
        $bodyTemplate = str_replace("{{ siteUrl('wishlist', { id: list.reference }) }}", '{{ shareUrl }}', $systemMessage->body);

        $subject = Wishlist::$plugin->getTemplates()->renderSandboxedString($systemMessage->subject, $variables);
        $textBody = Wishlist::$plugin->getTemplates()->renderSandboxedString($bodyTemplate, $variables);

        // Use custom template if configured, otherwise fall back to the one Craft uses for its own emails
        $craftVariables = [];

        if ($settings->templateEmail) {
            $template = $settings->templateEmail;
            $templateMode = View::TEMPLATE_MODE_SITE;
        } else {
            $craftTemplate = $this->_getCraftEmailTemplate();
            $template = $craftTemplate ?: '_special/email';
            $templateMode = $craftTemplate ? View::TEMPLATE_MODE_SITE : View::TEMPLATE_MODE_CP;

            // That template is shared with Craft's emails, so give it the variables Craft does
            $mailSettings = App::mailSettings();
            $craftVariables = [
                'emailKey' => $key,
                'fromEmail' => App::parseEnv($mailSettings->fromEmail),
                'replyToEmail' => App::parseEnv($mailSettings->replyToEmail),
                'fromName' => App::parseEnv($mailSettings->fromName),
                'user' => $variables['recipient'],
            ];
        }

        $htmlBody = null;

        try {
            $templateVariables = array_merge($variables, $craftVariables, [
                'language' => $language,
            ]);

            // Only add body variable when using Craft's default template
            if (!$settings->templateEmail) {
                // Preserve trusted message formatting while keeping request values plain text.
                $htmlVariables = $this->_getHtmlEmailVariables($variables);
                $htmlTextBody = Wishlist::$plugin->getTemplates()->renderSandboxedString($bodyTemplate, $htmlVariables, 'html');
                $templateVariables['body'] = Template::raw($this->_processEmailMarkdown($htmlTextBody));
            }

            $htmlBody = $view->renderTemplate($template, $templateVariables, $templateMode);

            if (empty(trim($htmlBody))) {
                $htmlBody = null;
            }
        } catch (Throwable $e) {
            Wishlist::error('Error rendering email template: {message}', [
                'message' => $e->getMessage(),
            ]);
        }

        $message = $mailer->compose()
            ->setSubject($subject)
            ->setTextBody($textBody);

        if ($htmlBody) {
            $message->setHtmlBody($htmlBody);
        }

        return $message;
    }

    private function _getCraftEmailTemplate(): ?string
    {
        // Craft only applies its HTML Email Template to messages it renders itself, so look it up the same way
        if (Craft::$app->edition->value < CmsEdition::Pro->value) {
            return null;
        }

        $mailer = Craft::$app->getMailer();

        // Overrides for each site were added in Craft 5.6
        $siteTemplate = $mailer->siteOverrides[Craft::$app->getSites()->getCurrentSite()->uid]['template'] ?? null;

        return $siteTemplate !== null ? App::parseEnv($siteTemplate) : $mailer->template;
    }
}
