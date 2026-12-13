<?php
namespace verbb\wishlist\widgets;

use verbb\wishlist\Wishlist;
use verbb\wishlist\helpers\WidgetHelper;

use Craft;
use craft\base\Widget;

use DateTime;

class MostSaved extends Widget
{
    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('wishlist', 'Most Saved Items');
    }

    public static function isSelectable(): bool
    {
        return (bool)Wishlist::$plugin->getListTypes()->getEditableListTypeIds();
    }

    public static function icon(): ?string
    {
        return 'ranking-star';
    }


    // Constants
    // =========================================================================

    public const DATE_RANGES = [7, 30, 90, 365];


    // Properties
    // =========================================================================

    public ?int $listTypeId = null;
    public ?string $elementType = null;
    public ?int $siteId = null;
    public ?int $dateRange = null;
    public int $limit = 10;


    // Public Methods
    // =========================================================================

    public function getTitle(): ?string
    {
        $parts = [];

        if (WidgetHelper::isAvailableElementType($this->elementType)) {
            $parts[] = $this->elementType::pluralDisplayName();
        }

        if ($this->listTypeId && $listType = Wishlist::$plugin->getListTypes()->getListTypeById($this->listTypeId)) {
            $parts[] = Craft::t('site', $listType->name);
        }

        if (!$parts) {
            return parent::getTitle();
        }

        return sprintf('%s – %s', parent::getTitle(), implode(', ', $parts));
    }

    public function getSubtitle(): ?string
    {
        return match ($this->dateRange) {
            7 => Craft::t('wishlist', 'Last 7 days'),
            30 => Craft::t('wishlist', 'Last 30 days'),
            90 => Craft::t('wishlist', 'Last 90 days'),
            365 => Craft::t('wishlist', 'Last year'),
            default => null,
        };
    }

    public function getBodyHtml(): ?string
    {
        $listTypeIds = WidgetHelper::getListTypeIds($this->listTypeId);

        if (!$listTypeIds) {
            return null;
        }

        $criteria = [
            'listTypeId' => $listTypeIds,
            'limit' => $this->limit,
        ];

        if ($this->elementType) {
            $criteria['elementType'] = $this->elementType;
        }

        if ($this->siteId) {
            $criteria['siteId'] = $this->siteId;
        }

        if ($this->dateRange) {
            $criteria['since'] = new DateTime("-{$this->dateRange} days");
        }

        return Craft::$app->getView()->renderTemplate('wishlist/_widgets/most-saved/body', [
            'rows' => $this->_loadElements(Wishlist::$plugin->getStats()->getMostSaved($criteria)),
            'dateRange' => $this->dateRange,
        ]);
    }

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('wishlist/_widgets/most-saved/settings', [
            'widget' => $this,
            'listTypeOptions' => WidgetHelper::getListTypeOptions(),
            'elementTypeOptions' => WidgetHelper::getElementTypeOptions($this->elementType),
            'siteOptions' => Craft::$app->getIsMultiSite() ? WidgetHelper::getSiteOptions() : [],
            'dateRangeOptions' => [
                ['label' => Craft::t('wishlist', 'All time'), 'value' => ''],
                ['label' => Craft::t('wishlist', 'Last 7 days'), 'value' => 7],
                ['label' => Craft::t('wishlist', 'Last 30 days'), 'value' => 30],
                ['label' => Craft::t('wishlist', 'Last 90 days'), 'value' => 90],
                ['label' => Craft::t('wishlist', 'Last year'), 'value' => 365],
            ],
        ]);
    }


    // Protected Methods
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();

        $rules[] = [['limit'], 'required'];
        $rules[] = [['limit'], 'integer', 'min' => 1, 'max' => 100];
        $rules[] = [['dateRange'], 'in', 'range' => self::DATE_RANGES];

        return $rules;
    }


    // Private Methods
    // =========================================================================

    /**
     * Loads the elements for the most saved rows with one query per element type, keeping the ranked order.
     *
     * Disabled elements stay in the results so editors can see their popularity, and each element is shown in the
     * widget's site when set, otherwise the current site where possible.
     */
    private function _loadElements(array $rows): array
    {
        $idsByType = [];

        foreach ($rows as $row) {
            if (WidgetHelper::isAvailableElementType($row['elementType'])) {
                $idsByType[$row['elementType']][] = $row['elementId'];
            }
        }

        $elements = [];
        $preferredSiteId = $this->siteId ?? Craft::$app->getSites()->getCurrentSite()->id;

        foreach ($idsByType as $elementType => $ids) {
            $query = $elementType::find()
                ->id($ids)
                ->status(null);

            if ($elementType::isLocalized()) {
                $query->site('*')->unique()->preferSites([$preferredSiteId]);
            }

            foreach ($query->all() as $element) {
                $elements[$element->id] = $element;
            }
        }

        $results = [];

        foreach ($rows as $row) {
            if (isset($elements[$row['elementId']])) {
                $results[] = [
                    'element' => $elements[$row['elementId']],
                    'saves' => $row['saves'],
                ];
            }
        }

        return $results;
    }
}
