<?php
namespace verbb\wishlist\controllers;

use verbb\wishlist\Wishlist;
use verbb\wishlist\elements\ListElement;
use verbb\wishlist\elements\Item;
use verbb\wishlist\models\ListType;

use Craft;
use craft\web\Controller;

use yii\web\BadRequestHttpException;
use yii\web\HttpException;
use yii\web\Response;

class ListTypesController extends Controller
{
    // Public Methods
    // =========================================================================

    public function init(): void
    {
        $this->requirePermission('wishlist-manageListTypes');

        parent::init();
    }

    public function actionListTypeIndex(): Response
    {
        $listTypes = Wishlist::$plugin->getListTypes()->getAllListTypes();

        return $this->renderTemplate('wishlist/list-types/index', compact('listTypes'));
    }

    public function actionEditListType(?int $listTypeId = null, ?ListType $listType = null): Response
    {
        $variables = [
            'listTypeId' => $listTypeId,
            'listType' => $listType,
        ];

        $variables['brandNewListType'] = false;

        if (empty($variables['listType'])) {
            if (!empty($variables['listTypeId'])) {
                $variables['listType'] = Wishlist::$plugin->getListTypes()->getListTypeById($listTypeId);

                if (!$variables['listType']) {
                    throw new HttpException(404);
                }
            } else {
                $variables['listType'] = new ListType();
                $variables['brandNewListType'] = true;
            }
        }

        if (!empty($variables['listTypeId'])) {
            $variables['title'] = $variables['listType']->name;
        } else {
            $variables['title'] = Craft::t('wishlist', 'Create a List Type');
        }

        $tabs = [
            'listTypeSettings' => [
                'label' => Craft::t('wishlist', 'Settings'),
                'url' => '#list-type-settings',
            ],
            'listFields' => [
                'label' => Craft::t('wishlist', 'List Fields'),
                'url' => '#list-fields',
            ],
            'itemFields' => [
                'label' => Craft::t('wishlist', 'Item Fields'),
                'url' => '#item-fields',
            ],
        ];

        $variables['tabs'] = $tabs;
        $variables['selectedTab'] = 'listTypeSettings';

        return $this->renderTemplate('wishlist/list-types/_edit', $variables);
    }

    public function actionSaveListType(): ?Response
    {
        $this->requirePostRequest();

        $listTypeId = Craft::$app->getRequest()->getParam('listTypeId');

        // The list type may have been deleted since the page was opened. Saving it would write project config without a UID.
        if ($listTypeId && !Wishlist::$plugin->getListTypes()->getListTypeById($listTypeId)) {
            throw new BadRequestHttpException("Invalid list type ID: $listTypeId");
        }

        $listType = new ListType();

        // Shared attributes
        $listType->id = $listTypeId;
        $listType->name = Craft::$app->getRequest()->getParam('name');
        $listType->handle = Craft::$app->getRequest()->getParam('handle');
        $listType->default = (bool)Craft::$app->getRequest()->getParam('default');

        // Set the list type field layout
        $fieldLayout = Craft::$app->getFields()->assembleLayoutFromPost();
        $fieldLayout->type = ListElement::class;
        $listType->getBehavior('listFieldLayout')->setFieldLayout($fieldLayout);

        // Set the item field layout
        $itemFieldLayout = Craft::$app->getFields()->assembleLayoutFromPost('item-layout');
        $itemFieldLayout->type = Item::class;
        $listType->getBehavior('itemFieldLayout')->setFieldLayout($itemFieldLayout);

        // Save it
        if (Wishlist::$plugin->getListTypes()->saveListType($listType)) {
            Craft::$app->getSession()->setNotice(Craft::t('wishlist', 'List type saved.'));

            // Without a response to return, Craft would render the edit page as well, which uses up the notice
            return $this->redirectToPostedUrl($listType);
        }

        Craft::$app->getSession()->setError(Craft::t('wishlist', 'Couldn’t save list type.'));

        // Send the listType back to the template
        Craft::$app->getUrlManager()->setRouteParams([
            'listType' => $listType,
        ]);

        return null;
    }

    public function actionDeleteListType(): Response
    {
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $listTypeId = Craft::$app->getRequest()->getRequiredBodyParam('id');

        Wishlist::$plugin->getListTypes()->deleteListTypeById($listTypeId);

        return $this->asJson(['success' => true]);
    }
}
