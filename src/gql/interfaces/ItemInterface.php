<?php
namespace verbb\wishlist\gql\interfaces;

use verbb\wishlist\elements\Item;
use verbb\wishlist\gql\types\generators\ItemGenerator;
use verbb\wishlist\helpers\Gql as GqlHelper;

use Craft;
use craft\gql\interfaces\Element;
use craft\gql\GqlEntityRegistry;

use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\Type;

class ItemInterface extends Element
{
    // Static Methods
    // =========================================================================

    public static function getTypeGenerator(): string
    {
        return ItemGenerator::class;
    }

    public static function getType($fields = null): Type
    {
        if ($type = GqlEntityRegistry::getEntity(self::getName())) {
            return $type;
        }

        $type = GqlEntityRegistry::createEntity(self::getName(), new InterfaceType([
            'name' => static::getName(),
            'fields' => self::class . '::getFieldDefinitions',
            'description' => 'This is the interface implemented by all items.',
            // Craft's method adds the `gqlTypePrefix` setting to the name, as it's part of the name the type is registered with
            'resolveType' => self::class . '::resolveElementTypeName',
        ]));

        ItemGenerator::generateTypes();

        return $type;
    }

    public static function getName(): string
    {
        return 'ItemInterface';
    }

    public static function getFieldDefinitions(): array
    {
        return Craft::$app->getGql()->prepareFieldDefinitions(array_merge(parent::getFieldDefinitions(), [
            'title' => [
                'name' => 'title',
                'type' => Type::string(),
                'description' => 'The linked element’s title, when permitted by the schema.',
                'resolve' => fn(Item $item) => GqlHelper::resolveItemElement($item)?->title,
            ],
            'listId' => [
                'name' => 'listId',
                'type' => Type::int(),
                'description' => 'The ID of the list the item belongs to.',
            ],
            'elementId' => [
                'name' => 'elementId',
                'type' => Type::int(),
                'description' => 'The ID of the element that the item relates to.',
                'resolve' => fn(Item $item) => GqlHelper::resolveItemElement($item)?->id,
            ],
            'elementClass' => [
                'name' => 'elementClass',
                'type' => Type::string(),
                'description' => 'The class of the element that the item relates to.',
                'resolve' => fn(Item $item) => GqlHelper::resolveItemElement($item) !== null ? $item->elementClass : null,
            ],
            'element' => [
                'name' => 'element',
                'type' => Element::getType(),
                'description' => 'The element that the item relates to.',
                'resolve' => fn(Item $item) => GqlHelper::resolveItemElement($item),
            ],
        ]), self::getName());
    }
}
