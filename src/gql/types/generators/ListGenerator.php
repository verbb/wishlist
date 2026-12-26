<?php
namespace verbb\wishlist\gql\types\generators;

use verbb\wishlist\elements\ListElement;
use verbb\wishlist\gql\interfaces\ListInterface;
use verbb\wishlist\gql\types\ListType;
use verbb\wishlist\helpers\Gql;

use Craft;
use craft\gql\base\Generator;
use craft\gql\base\GeneratorInterface;
use craft\gql\base\SingleGeneratorInterface;
use craft\gql\GqlEntityRegistry;

class ListGenerator extends Generator implements GeneratorInterface, SingleGeneratorInterface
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
        $typeName = ListElement::gqlTypeNameByContext(null);

        // Every list type has its own List Fields layout, but they all share this one type, so it holds the custom
        // fields from each of them. Where layouts use the same handle, the first layout's field wins.
        $layouts = $context ? [$context] : Craft::$app->getFields()->getLayoutsByType(ListElement::class);
        $contentFieldGqlTypes = [];

        foreach ($layouts as $layout) {
            $contentFieldGqlTypes += self::getContentFields($layout);
        }

        $contentFieldGqlTypes = Gql::prepareSharedContentFields($contentFieldGqlTypes);
        $listFields = Craft::$app->getGql()->prepareFieldDefinitions(array_merge(ListInterface::getFieldDefinitions(), $contentFieldGqlTypes), $typeName);

        return GqlEntityRegistry::getEntity($typeName) ?: GqlEntityRegistry::createEntity($typeName, new ListType([
            'name' => $typeName,
            'fields' => function() use ($listFields) {
                return $listFields;
            },
        ]));
    }
}
