<?php
namespace verbb\wishlist\helpers;

use craft\base\ElementInterface;
use craft\elements\ContentBlock;
use craft\elements\db\ElementQueryInterface;
use craft\fields\data\JsonData;

use CommerceGuys\Addressing\Country\Country;

class LineItemHelper
{
    // Static Methods
    // =========================================================================

    public static function getFieldOptions(ElementInterface $element): array
    {
        $options = $element->getFieldValues();

        // Commerce stores options as JSON, which loses what's in these values. A relation field would store its query
        // settings, and not the chosen elements. Use the value the field saves instead. Other field objects keep their
        // shape, because templates can already read them. Early versions of Craft 5 don't have every class here, which
        // is fine for `instanceof`.
        foreach ($options as $handle => $value) {
            if ($value instanceof ContentBlock) {
                // Only keep the block's own fields, and not the rest of the nested element
                $options[$handle] = $value->getSerializedFieldValues();
            } elseif ($value instanceof ElementQueryInterface || $value instanceof Country || $value instanceof JsonData) {
                $options[$handle] = $element->getSerializedFieldValues([$handle])[$handle];
            }
        }

        return $options;
    }
}
