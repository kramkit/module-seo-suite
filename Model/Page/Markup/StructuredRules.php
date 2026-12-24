<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page\Markup;

use InvalidArgumentException;
use stdClass;

final class StructuredRules
{
    private const TYPES = ['product', 'category', 'filtered', 'cms', 'home', 'landing', 'brand', 'search'];
    private const TOKENS = ['{{title}}', '{{description}}', '{{url}}', '{{image}}', '{{store}}', '{{sku}}'];

    public static function parse(mixed $data): array
    {
        if (!$data instanceof stdClass || count((array) $data) > 32) {
            throw new InvalidArgumentException((string) __('Enter an object with up to 32 named rules.'));
        }
        $rules = [];
        $tokens = 0;
        foreach ($data as $name => $rule) {
            if (
                !preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $name) || !$rule instanceof stdClass
                || array_diff(array_keys((array) $rule), ['types', 'paths', 'node', 'replace', 'speakable'])
                || !self::strings($rule->types ?? null, 8, static fn ($v) => in_array($v, self::TYPES, true))
                || (property_exists($rule, 'paths') && !self::strings(
                    $rule->paths,
                    100,
                    static fn ($v) => preg_match('~^/(?!/)[^\s?#*]{0,500}\*?$~uD', $v)
                ))
                || (property_exists($rule, 'replace') && !is_bool($rule->replace))
                || (property_exists($rule, 'speakable') && !self::strings(
                    $rule->speakable,
                    10,
                    static fn ($v) => strlen($v) <= 150
                        && preg_match('/^[.#]?[a-zA-Z_][\w-]*(?:(?: [.#]?|[.#])[a-zA-Z_][\w-]*)*$/D', $v)
                ))
                || (!isset($rule->node) && (empty($rule->speakable) || !empty($rule->replace)))
            ) {
                throw new InvalidArgumentException((string) __(
                    'Check the name, page types, paths and selectors in rule %1.',
                    $name
                ));
            }
            $item = (array) $rule;
            if (property_exists($rule, 'node')) {
                if (
                    !$rule->node instanceof stdClass || !isset($rule->node->{'@type'})
                    || count((array) $rule->node) < 2 || !self::valid($rule->node, $tokens)
                ) {
                    throw new InvalidArgumentException((string) __(
                        'Check the schema type, properties and placeholders in rule %1.',
                        $name
                    ));
                }
                $encoded = json_encode($rule->node, JSON_THROW_ON_ERROR);
                $item['node'] = json_decode($encoded, true, 12, JSON_THROW_ON_ERROR);
            }
            $rules[$name] = $item;
        }
        return $rules;
    }

    private static function strings(mixed $list, int $max, callable $accept): bool
    {
        if (!is_array($list) || !$list || count($list) > $max) {
            return false;
        }
        foreach ($list as $value) {
            if (!is_string($value) || !$accept($value)) {
                return false;
            }
        }
        return true;
    }

    private static function valid(mixed $value, int &$tokens): bool
    {
        if (is_string($value)) {
            $rest = str_replace(self::TOKENS, '', $value, $count);
            $tokens += $count;
            return $tokens <= 128 && strlen($value) <= 6000 && trim($value) !== ''
                && !preg_match('/\{\{|\}\}|[<>]|^\s*(javascript|data|vbscript):/i', $rest);
        }
        if (!is_array($value) && !$value instanceof stdClass) {
            return is_bool($value) || is_int($value) || (is_float($value) && is_finite($value));
        }
        if (!(array) $value) {
            return false;
        }
        foreach ($value as $key => $child) {
            if ($key === '@type') {
                if (!is_string($child) || !preg_match('/^[A-Z][a-zA-Z0-9]{0,79}$/D', $child) || $child === 'FAQPage') {
                    return false;
                }
            } elseif (
                ($value instanceof stdClass && !preg_match('/^[a-zA-Z][a-zA-Z0-9]{0,79}$/D', (string) $key))
                || !self::valid($child, $tokens)
            ) {
                return false;
            }
        }
        return true;
    }

    public static function apply(array $graph, array $rules, string $type, string $path, array $values): array
    {
        $targets = [];
        foreach ($graph as $index => $node) {
            $targets[$node['@type']] = $index;
        }
        $variables = [];
        foreach (self::TOKENS as $key) {
            $variables[$key] = $values[trim($key, '{}')] ?? '';
        }
        $selectors = [];
        foreach ($rules as $name => $rule) {
            if (!in_array($type, $rule['types'], true) || !self::matches($path, $rule['paths'] ?? [])) {
                continue;
            }
            $selectors = array_merge($selectors, $rule['speakable'] ?? []);
            if (!isset($rule['node'])) {
                continue;
            }
            $node = $rule['node'];
            $missing = false;
            array_walk_recursive($node, static function (&$value) use ($variables, &$missing): void {
                if (is_string($value)) {
                    foreach ($variables as $key => $replacement) {
                        if ($replacement === '' && str_contains($value, $key)) {
                            $missing = true;
                        }
                    }
                    $value = strtr($value, $variables);
                }
            });
            if ($missing) {
                continue;
            }
            if (!empty($rule['replace'])) {
                $index = $targets[$node['@type']] ?? null;
                if ($index !== null && isset($graph[$index]['@id'])) {
                    $graph[$index] = ['@id' => $graph[$index]['@id']] + $node;
                    unset($targets[$node['@type']]);
                }
            } else {
                $graph[] = ['@id' => $values['url'] . '#custom-' . $name] + $node;
            }
        }
        if ($selectors) {
            $id = $values['url'] . '#webpage';
            $index = null;
            foreach ($graph as $position => $node) {
                if (($node['@id'] ?? null) === $id) {
                    $index = $position;
                    break;
                }
            }
            if ($index === null) {
                $index = count($graph);
                $graph[] = ['@type' => 'WebPage', '@id' => $id, 'url' => $values['url']];
            }
            $graph[$index]['speakable'] = [
                '@type' => 'SpeakableSpecification', 'cssSelector' => array_values(array_unique($selectors)),
            ];
        }
        return $graph;
    }

    private static function matches(string $path, array $paths): bool
    {
        foreach ($paths as $pattern) {
            $prefix = str_ends_with($pattern, '*') && str_starts_with($path, substr($pattern, 0, -1));
            if ($pattern === $path || $prefix) {
                return true;
            }
        }
        return !$paths;
    }
}
