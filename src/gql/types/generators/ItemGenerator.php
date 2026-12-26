<?php
namespace verbb\wishlist\gql\types\generators;

use verbb\wishlist\elements\Item;
use verbb\wishlist\gql\interfaces\ItemInterface;
use verbb\wishlist\gql\types\ItemType;
use verbb\wishlist\helpers\Gql;

use Craft;
use craft\gql\base\Generator;
use craft\gql\base\GeneratorInterface;
use craft\gql\base\SingleGeneratorInterface;
use craft\gql\GqlEntityRegistry;

class ItemGenerator extends Generator implements GeneratorInterface, SingleGeneratorInterface
{
    // Static Methods
    // =========================================================================

    public static function generateTypes(mixed $context = null): array
    {
        $type = static::generateType($context);

        return [$type->name => $type];
    }

    public static function generateType(mixed $context): mixed
    {
        $typeName = Item::gqlTypeNameByContext(null);

        // Every list type has its own Item Fields layout, but they all share this one type, so it holds the custom
        // fields from each of them. Where layouts use the same handle, the first layout's field wins.
        $layouts = $context ? [$context] : Craft::$app->getFields()->getLayoutsByType(Item::class);
        $contentFieldGqlTypes = [];

        foreach ($layouts as $layout) {
            $contentFieldGqlTypes += self::getContentFields($layout);
        }

        $contentFieldGqlTypes = Gql::prepareSharedContentFields($contentFieldGqlTypes);
        $itemFields = Craft::$app->getGql()->prepareFieldDefinitions(array_merge(ItemInterface::getFieldDefinitions(), $contentFieldGqlTypes), $typeName);

        return GqlEntityRegistry::getEntity($typeName) ?: GqlEntityRegistry::createEntity($typeName, new ItemType([
            'name' => $typeName,
            'fields' => function() use ($itemFields) {
                return $itemFields;
            },
        ]));
    }
}
