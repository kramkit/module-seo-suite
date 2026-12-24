<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page;

final class Conditions
{
    public const ORDER = ['gte', 'lte', 'gt', 'lt'];
    public const NUMERIC = ['eq', 'neq', ...self::ORDER];
    public const ATTRIBUTE = ['eq', 'neq', 'starts', 'contains', ...self::ORDER];

    private const LIMIT = 24;
    private const OPERATORS = [
        'id' => ['eq', 'neq'],
        'set' => ['eq', 'neq'],
        'category' => ['eq', 'neq'],
        'store' => ['eq', 'neq'],
        'sku' => ['eq', 'neq', 'starts', 'contains'],
        'path' => ['eq', 'neq', 'starts'],
        'attribute' => self::ATTRIBUTE,
        'price' => self::NUMERIC,
    ];

    public static function valid(mixed $group, string $type): bool
    {
        if (
            !is_array($group) || array_diff(array_keys($group), ['match', 'terms'])
            || !in_array($group['match'] ?? null, ['all', 'any'], true)
            || !is_array($group['terms'] ?? null) || !array_is_list($group['terms'])
            || count($group['terms']) < 1 || count($group['terms']) > self::LIMIT
        ) {
            return false;
        }

        foreach ($group['terms'] as $term) {
            if (!self::validTerm($term, $type)) {
                return false;
            }
        }
        return true;
    }

    private static function validTerm(mixed $term, string $type): bool
    {
        if (
            !is_array($term) || !is_string($term['field'] ?? null) || !isset(self::OPERATORS[$term['field']])
            || !in_array($term['op'] ?? null, self::OPERATORS[$term['field']], true)
        ) {
            return false;
        }

        $field = $term['field'];
        $value = $term['value'] ?? null;
        $keys = $field === 'attribute' ? ['field', 'code', 'op', 'value'] : ['field', 'op', 'value'];
        if (
            array_diff(array_keys($term), $keys)
            || (in_array($field, ['attribute', 'price'], true) && $type !== 'product')
        ) {
            return false;
        }
        if (in_array($type, [...Rules::PATH_TYPES, 'search'], true) && !in_array($field, ['store', 'path'], true)) {
            return false;
        }
        if (
            ($field === 'sku' && !in_array($type, ['', 'product'], true))
            || (in_array($field, ['set', 'category'], true)
                && !in_array($type, ['', 'product', 'category', 'filtered'], true))
        ) {
            return false;
        }
        return match ($field) {
            'sku' => is_string($value) && strlen($value) <= 255 && trim($value) !== ''
                && !preg_match('/[\x00-\x1f\x7f]/', $value),
            'path' => is_string($value) && Rules::validUrl($value, false, true),
            'price' => self::decimal($value, false),
            'attribute' => self::publicCode($term['code'] ?? null)
                && is_string($value) && strlen($value) <= 255 && trim($value) !== ''
                && preg_match('/\A[^\x00-\x1f\x7f]+\z/uD', $value) === 1
                && (!in_array($term['op'], self::ORDER, true) || self::decimal($value)),
            default => is_int($value) && $value > 0 && $value <= 4294967295
        };
    }

    public static function publicCode(mixed $code): bool
    {
        return is_string($code)
            && preg_match('/\A[a-z][a-z0-9_]{0,59}\z/D', $code) === 1
            && !str_starts_with($code, 'kramkit_')
            && !in_array($code, [
                'price', 'base_price', 'special_price', 'tier_price', 'group_price', 'final_price', 'min_price',
                'max_price', 'minimal_price', 'attribute_set_id', 'entity_id', 'row_id', 'type_id', 'status',
                'visibility', 'website_ids', 'category_ids'
            ], true)
            && !preg_match(
                '/(?:\A|_)(?:cost|margin|profit|supplier|vendor|wholesale|tax|inventory|stock|warehouse|internal'
                . '|private|confidential|password|secret|token|keypair|credential|credentials|api_key|access_key'
                . '|license_key|merchant_key|auth|encryption)(?:_|\z)/D',
                $code
            );
    }

    public static function decimal(mixed $value, bool $signed = true): bool
    {
        $pattern = $signed ? '/\A-?[0-9]{1,8}(?:\.[0-9]{1,6})?\z/D' : '/\A[0-9]{1,8}(?:\.[0-9]{1,6})?\z/D';
        return is_string($value) && preg_match($pattern, $value) === 1;
    }

    public static function matches(array $group, array $context, int $storeId): bool
    {
        $all = $group['match'] === 'all';
        foreach ($group['terms'] as $term) {
            if (self::matchesTerm($term, $context, $storeId) !== $all) {
                return !$all;
            }
        }
        return $all;
    }

    private static function matchesTerm(array $term, array $context, int $storeId): bool
    {
        $field = $term['field'];
        if ($field === 'attribute' || $field === 'price') {
            return ($context['type'] ?? null) === 'product' && self::matchesProductTerm($term, $context);
        }
        $candidate = match ($field) {
            'store' => $storeId > 0 ? $storeId : null,
            'category' => in_array($context['type'] ?? null, ['product', 'category', 'filtered'], true)
                ? ($context['categories'] ?? null) : null,
            'sku' => ($context['type'] ?? null) === 'product' ? ($context['sku'] ?? null) : null,
            'id', 'set' => ($context[$field] ?? 0) > 0 ? $context[$field] : null,
            default => $context[$field] ?? null
        };
        if ($candidate === null || $candidate === '') {
            return false;
        }

        $value = $term['value'];
        $equal = is_array($candidate) ? in_array($value, $candidate, true) : $candidate === $value;
        return match ($term['op']) {
            'eq' => $equal,
            'neq' => !$equal,
            'starts' => str_starts_with($candidate, $value),
            'contains' => str_contains($candidate, $value)
        };
    }

    private static function matchesProductTerm(array $term, array $context): bool
    {
        $operator = $term['op'];
        $value = $term['value'];
        if ($term['field'] === 'price') {
            return self::compareDecimal($context['price'] ?? null, $operator, $value, false);
        }

        $attribute = $context['attributes'][$term['code']] ?? [];
        $candidate = $attribute['value'] ?? null;
        $input = $attribute['input'] ?? '';
        if ($candidate === null || !self::validAttributeOperand($input, $operator, $value)) {
            return false;
        }
        if ($input === 'price' || $input === 'decimal' || in_array($operator, self::ORDER, true)) {
            return self::compareDecimal($candidate, $operator, $value);
        }
        $equal = is_array($candidate) ? in_array($value, $candidate, true) : $candidate === $value;
        return match ($operator) {
            'eq' => $equal,
            'neq' => !$equal,
            'starts' => str_starts_with($candidate, $value),
            'contains' => str_contains($candidate, $value)
        };
    }

    public static function attributeOperators(string $input): array
    {
        return match ($input) {
            'boolean', 'select', 'multiselect' => ['eq', 'neq'],
            'text', 'textarea' => self::ATTRIBUTE,
            'price', 'decimal' => self::NUMERIC,
            default => [],
        };
    }

    public static function validAttributeOperand(string $input, string $operator, string $value): bool
    {
        if (!in_array($operator, self::attributeOperators($input), true)) {
            return false;
        }
        return match ($input) {
            'boolean' => $value === '0' || $value === '1',
            'select', 'multiselect' => preg_match('/\A[1-9][0-9]{0,9}\z/D', $value) === 1,
            'price', 'decimal' => self::decimal($value),
            default => !in_array($operator, self::ORDER, true) || self::decimal($value),
        };
    }

    private static function compareDecimal(mixed $candidate, string $operator, string $value, bool $signed = true): bool
    {
        if (!self::decimal($candidate, $signed) || !self::decimal($value, $signed)) {
            return false;
        }
        // Eight integral and six fractional digits fit within the precision of a PHP double.
        $order = (float) $candidate <=> (float) $value;
        return match ($operator) {
            'eq' => $order === 0,
            'neq' => $order !== 0,
            'gte' => $order >= 0,
            'lte' => $order <= 0,
            'gt' => $order > 0,
            'lt' => $order < 0
        };
    }
}
