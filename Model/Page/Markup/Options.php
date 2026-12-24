<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page\Markup;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Rules;
use stdClass;

final class Options
{
    private const PAGE_TYPES = ['product', 'category', 'filtered', 'landing', 'brand', 'cms', 'home'];
    private const PAGE = [
        'enabled' => 'bool', 'description' => 'bool', 'items' => 'bool', 'offers' => 'bool',
        'noindex_restriction' => 'bool', 'image' => ['base', 'small_image', 'thumbnail', 'gallery'],
        'limit' => 'list_limit',
    ];
    private const SOCIAL = [
        'enabled' => 'bool', 'title_attribute' => 'attribute', 'description_attribute' => 'attribute',
        'description_limit' => 'text_limit', 'image' => ['base', 'small_image', 'thumbnail', 'gallery'],
        'image_url' => 'url',
    ];
    private const ACTION = [
        'enabled' => 'bool', 'selector' => 'selector', 'action' => ['click', 'view'],
    ];
    private const CONDITIONS = ['new', 'used', 'damaged', 'refurbished'];
    private const GROUPS = [
        'site' => [
            'name' => 'text', 'description' => 'text', 'search' => 'bool', 'image' => 'url',
            'fb_app_id' => 'numeric_id',
        ],
        'seller' => [
            'enabled' => 'bool',
            'type' => ['Organization', 'OnlineStore', 'LocalBusiness', 'Store', 'DepartmentStore',
                'ClothingStore', 'ElectronicsStore', 'HomeGoodsStore', 'SportingGoodsStore'],
            'scope' => ['all', 'home'], 'name' => 'text', 'description' => 'text', 'image' => 'url',
            'opening_hours' => 'hours', 'same_as' => 'urls', 'phone' => 'text', 'fax' => 'text',
            'email' => 'email', 'country' => 'country', 'location' => 'text', 'region' => 'text',
            'street' => 'text', 'postal_code' => 'text', 'price_range' => 'text',
        ],
        'product' => [
            'image' => ['base', 'small_image', 'thumbnail', 'gallery'], 'sku' => 'bool', 'sku_attribute' => 'attribute',
            'description_attribute' => 'attribute', 'description_limit' => 'text_limit', 'category' => ['none', 'first', 'deepest'],
            'related' => 'bool', 'same_as_attribute' => 'attribute', 'identifier_attribute' => 'attribute',
            'model_attribute' => 'attribute', 'weight_unit' => ['KGM', 'LBR'],
            'attributes' => 'properties', 'measurements' => [
                'weight' => ['attribute' => 'attribute', 'unit' => 'unit'],
                'width' => ['attribute' => 'attribute', 'unit' => 'unit'],
                'height' => ['attribute' => 'attribute', 'unit' => 'unit'],
                'depth' => ['attribute' => 'attribute', 'unit' => 'unit'],
            ],
            'condition_attribute' => 'attribute', 'condition_map' => 'condition_map', 'condition_default' => self::CONDITIONS,
            'availability_fallback' => ['legacy', 'omit', 'out_of_stock'], 'include_unavailable' => 'bool',
            'variant_limit' => 'variant_limit', 'variant_mode' => ['group', 'aggregate', 'multiple'],
            'unmapped_attributes' => ['additional_property', 'omit'], 'variant_mapping' => 'properties',
            'properties' => 'properties', 'price_from' => 'date', 'price_until' => 'date',
            'individual_reviews' => 'bool', 'review_limit' => 'review_limit', 'rating_scale' => 'rating_scale',
        ],
        'shipping' => [
            'enabled' => 'bool', 'countries' => 'countries', 'free' => 'bool', 'free_attribute' => 'attribute',
            'cost' => 'money', 'max_cost' => 'money', 'handling_min' => 'days', 'handling_max' => 'days',
            'transit_min' => 'days', 'transit_max' => 'days', 'business_days' => 'weekdays', 'cutoff' => 'time',
        ],
        'returns' => [
            'enabled' => 'bool', 'source' => ['store', 'attribute'], 'attribute' => 'attribute',
            'countries' => 'countries', 'policy' => ['finite', 'unlimited', 'not_permitted'], 'days' => 'days',
            'methods' => 'return_methods', 'fees' => ['free', 'customer', 'shipping'], 'shipping_fee' => 'money',
        ],
    ];

    public function __construct(private readonly Config $config)
    {
    }

    public function get(string $group, int $storeId): array
    {
        try {
            return self::parse($group, $this->config->value('markup_advanced/' . $group, $storeId));
        } catch (\InvalidArgumentException) {
            return [];
        }
    }

    public static function parse(string $group, string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }
        if (strlen($raw) > 65536) {
            throw new \InvalidArgumentException('The profile is larger than 64 KiB.');
        }

        try {
            $data = json_decode($raw, false, 12, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new \InvalidArgumentException('Enter a valid JSON object.', 0, $error);
        }

        if ($group === 'structured_rules') {
            return StructuredRules::parse($data);
        }

        $layout = match ($group) {
            'pages' => array_fill_keys(self::PAGE_TYPES, self::PAGE),
            'open_graph', 'x_cards' => array_fill_keys(self::PAGE_TYPES, self::SOCIAL)
                + ($group === 'x_cards' ? ['handle' => 'handle', 'creator' => 'handle'] : []),
            'analytics' => array_fill_keys(self::PAGE_TYPES, self::ACTION) + ['enabled' => 'bool'],
            default => self::GROUPS[$group] ?? throw new \InvalidArgumentException('Unknown markup profile.'),
        };
        $result = self::object($data, $layout, $group);

        foreach ([['handling_min', 'handling_max'], ['transit_min','transit_max'], ['cost','max_cost'],
            ['price_from', 'price_until']] as [$min, $max]) {
            if (isset($result[$min], $result[$max]) && $result[$min] > $result[$max]) {
                throw new \InvalidArgumentException($min . ' must not exceed ' . $max . '.');
            }
        }
        if ($group === 'returns' && ($result['enabled'] ?? false) && ($result['source'] ?? 'store') === 'store'
            && (empty($result['countries']) || empty($result['policy'])
                || ($result['policy'] === 'finite' && !isset($result['days']))
                || (($result['fees'] ?? '') === 'shipping' && !isset($result['shipping_fee'])))
        ) {
            throw new \InvalidArgumentException('Complete the country, return period and selected fee settings.');
        }
        if ($group === 'returns' && ($result['source'] ?? '') === 'attribute' && empty($result['attribute'])) {
            throw new \InvalidArgumentException('Select an attribute for the product return policy.');
        }
        if ($group === 'shipping' && ($result['enabled'] ?? false) && empty($result['countries'])) {
            throw new \InvalidArgumentException('Select a destination country for shipping.');
        }
        if ($group === 'shipping' && isset($result['max_cost']) && !isset($result['cost'])) {
            throw new \InvalidArgumentException('Set the minimum cost when publishing a shipping cost range.');
        }
        foreach ($result['measurements'] ?? [] as $measurement) {
            if (!isset($measurement['attribute'], $measurement['unit'])) {
                throw new \InvalidArgumentException('Each measurement needs an attribute and a unit.');
            }
        }

        return $result;
    }

    private static function object(mixed $value, array $layout, string $path): array
    {
        if (!$value instanceof stdClass) {
            throw new \InvalidArgumentException($path . ' must be an object.');
        }

        $result = [];
        foreach (get_object_vars($value) as $key => $entry) {
            $kind = $layout[$key] ?? null;
            if ($kind === null) {
                throw new \InvalidArgumentException($path . '.' . $key . ' is not a supported field.');
            }
            if (is_array($kind) && !array_is_list($kind)) {
                $result[$key] = self::object($entry, $kind, $path . '.' . $key);
            } elseif (in_array($kind, ['condition_map', 'properties'], true)) {
                $result[$key] = self::map($entry, $kind, $path . '.' . $key);
            } elseif (self::valid($entry, $kind)) {
                $result[$key] = $entry;
            } else {
                throw new \InvalidArgumentException($path . '.' . $key . ' has an invalid value.');
            }
        }
        return $result;
    }

    private static function map(mixed $value, string $kind, string $path): array
    {
        if (!$value instanceof stdClass || count(get_object_vars($value)) > 40) {
            throw new \InvalidArgumentException($path . ' must be a map with at most 40 entries.');
        }
        foreach (get_object_vars($value) as $key => $entry) {
            if (!self::valid((string) $key, 'text') || !self::valid($entry, $kind === 'properties' ? 'attribute' : self::CONDITIONS)) {
                throw new \InvalidArgumentException($path . ' contains an invalid mapping.');
            }
        }
        return (array) $value;
    }

    private static function valid(mixed $value, array|string $kind): bool
    {
        if (is_array($kind)) {
            return in_array($value, $kind, true);
        }
        return match ($kind) {
            'bool' => is_bool($value),
            'text' => is_string($value) && strlen($value) <= 4096,
            'attribute' => is_string($value) && preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D', $value) === 1,
            'unit' => is_string($value) && preg_match('/\A[A-Z0-9]{1,8}\z/D', $value) === 1,
            'numeric_id' => is_string($value) && preg_match('/\A[0-9]{1,30}\z/D', $value) === 1,
            'url' => is_string($value) && Rules::validUrl($value, true, false),
            'country' => is_string($value) && preg_match('/\A[A-Z]{2}\z/D', $value) === 1,
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'handle' => is_string($value) && preg_match('/\A@[A-Za-z0-9_]{1,15}\z/D', $value) === 1,
            'date' => is_string($value) && self::date($value),
            'time' => is_string($value) && preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?(?:Z|[+-](?:0[0-9]|1[0-4]):[0-5][0-9])?\z/D', $value) === 1,
            'selector' => is_string($value) && preg_match('/\A[.#a-zA-Z][0-9a-zA-Z .#_>,:+~\[\]="' . "'" . '-]{0,199}\z/D', $value) === 1,
            'money' => (is_int($value) || is_float($value)) && is_finite((float) $value) && $value >= 0 && $value <= 1e9,
            'text_limit' => self::bounded($value, 0, 1000),
            'list_limit' => self::bounded($value, 1, 50),
            'variant_limit' => self::bounded($value, 2, 100),
            'review_limit' => self::bounded($value, 0, 50),
            'rating_scale' => self::bounded($value, 2, 10),
            'days' => self::bounded($value, 0, 3650),
            'hours' => self::list($value, static fn ($hour): bool =>
                is_string($hour) && preg_match('/\A(?:Mo|Tu|We|Th|Fr|Sa|Su)(?:(?:-|,)(?:Mo|Tu|We|Th|Fr|Sa|Su))* (?:[01]\d|2[0-3]):[0-5]\d-(?:[01]\d|2[0-3]):[0-5]\d\z/D', $hour) === 1),
            'urls' => self::list($value, static fn ($url): bool => self::valid($url, 'url')),
            'countries' => self::list($value, static fn ($country): bool => self::valid($country, 'country')),
            'weekdays' => self::list($value, static fn ($day): bool =>
                in_array($day, ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'], true)),
            'return_methods' => self::list($value, static fn ($method): bool =>
                in_array($method, ['mail', 'store', 'kiosk'], true)),
            default => false,
        };
    }

    private static function bounded(mixed $value, int $min, int $max): bool
    {
        return is_int($value) && $value >= $min && $value <= $max;
    }

    private static function list(mixed $value, callable $valid): bool
    {
        return is_array($value) && count($value) <= 30 && array_filter($value, $valid) === $value;
    }

    private static function date(string $value): bool
    {
        return preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/D', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
