<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page;

use KramKit\SeoSuite\Model\Link\StorePath;
use Magento\Framework\Exception\LocalizedException;

final class Rules
{
    public const FIELDS = ['title', 'description', 'keywords', 'h1', 'body', 'short', 'alt', 'url_key'];
    public const PATH_TYPES = ['landing', 'brand'];
    private const TYPES = ['product', 'category', 'cms', 'home', 'filtered', 'search', ...self::PATH_TYPES];
    private const SELECTORS = ['type', 'ids', 'sets', 'categories', 'filters', 'path', 'priority', 'mode', 'cron', 'conditions'];

    public function __construct(private readonly Text $text)
    {
    }

    public static function decode(string $value, bool $list = true): array
    {
        if (trim($value) === '') {
            return [];
        }
        try {
            $data = json_decode($value, true, 12, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new LocalizedException(__('Invalid JSON in SEO settings.'));
        }
        if (!is_array($data) || ($data && $list !== array_is_list($data)) || count($data) > 1000) {
            throw new LocalizedException(__('Check the SEO JSON structure and limit it to 1000 entries.'));
        }
        return $data;
    }

    public function parse(string $value, bool $numbered = false): array
    {
        $rules = self::decode($value);
        $allowed = [...self::SELECTORS, ...self::FIELDS, 'canonical', 'robots', 'product_schema', 'gallery', 'cms_block'];
        foreach ($rules as $i => $rule) {
            $error = new LocalizedException(__('Invalid SEO rule at position %1.', $i + 1));
            if (
                !is_array($rule) || array_diff(array_keys($rule), $allowed)
                || !array_diff(array_keys($rule), self::SELECTORS)
                || (isset($rule['type']) && !in_array($rule['type'], self::TYPES, true))
                || !in_array($rule['mode'] ?? 'replace', ['replace', 'missing'], true)
                || (isset($rule['product_schema']) && (($rule['type'] ?? '') !== 'product'
                    || !in_array($rule['product_schema'], ['enable', 'disable'], true)))
                || (isset($rule['gallery']) && (($rule['type'] ?? '') !== 'product'
                    || !is_string($rule['gallery']) || trim($rule['gallery']) === ''))
                || (isset($rule['cms_block']) && (($rule['type'] ?? '') === 'search'
                    || !is_string($rule['cms_block'])
                    || preg_match('/\A[a-zA-Z0-9_][a-zA-Z0-9_-]{0,79}\z/D', $rule['cms_block']) !== 1))
                || !is_int($rule['priority'] ?? 0) || !is_bool($rule['cron'] ?? false)
                || !in_array($rule['robots'] ?? '', ['', 'INDEX,FOLLOW', 'INDEX,NOFOLLOW',
                    'NOINDEX,FOLLOW', 'NOINDEX,NOFOLLOW'], true)
                || array_filter($rule, 'is_null')
                || (isset($rule['conditions']) && !Conditions::valid($rule['conditions'], $rule['type'] ?? ''))
            ) {
                throw $error;
            }
            if (
                in_array($rule['type'] ?? '', self::PATH_TYPES, true)
                && (!is_string($rule['path'] ?? null)
                    || !(new StorePath())->isPublic($rule['path'])
                    || array_intersect(['ids', 'sets', 'categories', 'filters', 'cron', 'body', 'short', 'url_key', 'alt'], array_keys($rule)))
            ) {
                throw $error;
            }
            foreach (['ids', 'sets', 'categories'] as $key) {
                if (isset($rule[$key])) {
                    $ids = $rule[$key];
                    if (
                        !is_array($ids) || !array_is_list($ids) || !$ids || array_filter(
                            $ids,
                            static fn($id) => !is_int($id) || $id < 1
                        )
                    ) {
                        throw $error;
                    }
                }
            }
            if (isset($rule['filters'])) {
                if (!is_array($rule['filters']) || !$rule['filters']) {
                    throw $error;
                }
                foreach ($rule['filters'] as $code => $id) {
                    if (!is_string($code) || (!is_int($id) && !is_string($id))) {
                        throw $error;
                    }
                }
            }
            foreach (['path', 'canonical'] as $key) {
                if (isset($rule[$key])) {
                    $url = $rule[$key];
                    if (!is_string($url) || !self::validUrl($url, $key === 'canonical', true)) {
                        throw $error;
                    }
                }
            }
            foreach (self::FIELDS as $key) {
                if (isset($rule[$key])) {
                    if (!is_string($rule[$key]) || trim($rule[$key]) === '') {
                        throw $error;
                    }
                    $this->text->validate($rule[$key]);
                }
            }
            if (isset($rule['gallery'])) {
                $this->text->validate($rule['gallery'], true);
            }
            if ($numbered) {
                $rules[$i]['_position'] = $i + 1;
            }
        }
        usort($rules, static fn($a, $b) => ($b['priority'] ?? 0) <=> ($a['priority'] ?? 0));
        return $rules;
    }

    public static function validUrl(string $url, bool $absolute, bool $relative): bool
    {
        if (
            $url === '' || strlen($url) > 2048 || preg_match('~[\s<>"\'\\\\?#\x00-\x1f]|%(?![a-f0-9]{2})~i', $url)
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)|[\x00-\x1f\\\\]~', rawurldecode($url))
        ) {
            return false;
        }
        if ($relative && str_starts_with($url, '/')) {
            return !str_starts_with(rawurldecode($url), '//');
        }
        return $absolute && preg_match('~^https?://~i', $url)
            && filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_USER) === null;
    }

    public function matches(array $rule, array $context, int $storeId = 0): bool
    {
        $type = $context['type'] ?? null;
        $ruleType = $rule['type'] ?? null;
        $pathTemplate = in_array($ruleType, self::PATH_TYPES, true)
            && in_array($type, ['category', 'filtered', 'cms'], true);
        if (
            ($ruleType !== null && $ruleType !== $type && !$pathTemplate)
            || (isset($rule['path']) && $rule['path'] !== $context['path'])
            || (isset($rule['ids']) && !in_array($context['id'], $rule['ids'], true))
            || (isset($rule['sets']) && !in_array($context['set'] ?? 0, $rule['sets'], true))
            || (isset($rule['categories']) && !array_intersect($context['categories'] ?? [], $rule['categories']))
            || (isset($rule['conditions']) && !Conditions::matches($rule['conditions'], $context, $storeId))
        ) {
            return false;
        }
        if (isset($rule['filters'])) {
            $active = $context['filters'] ?? [];
            if (count($active) !== count($rule['filters'])) {
                return false;
            }
            foreach ($rule['filters'] as $key => $id) {
                if (!isset($active[$key]) || ($id !== '*' && (string) $active[$key] !== (string) $id)) {
                    return false;
                }
            }
        }
        return true;
    }

    public function groups(string $value): array
    {
        $groups = self::decode($value);
        $assigned = [];
        foreach ($groups as $i => $group) {
            $error = new LocalizedException(__('Invalid or ambiguous language group %1.', $i + 1));
            if (!is_array($group) || count($group) < 2) {
                throw $error;
            }
            $local = [];
            foreach ($group as $code => $url) {
                if (
                    !preg_match('/^(?:[a-z]{2,3}(?:-[A-Z][a-z]{3})?(?:-[A-Z]{2})?|x-default)$/D', (string) $code)
                    || !is_string($url) || !self::validUrl($url, true, false) || isset($assigned[$url])
                ) {
                    throw $error;
                }
                $local[$url] = true;
            }
            $assigned += $local;
        }
        return $groups;
    }
}
