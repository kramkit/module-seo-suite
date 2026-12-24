<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\View\Page\Config as Head;
use Magento\Store\Model\Store;

final class Indexing
{
    public function __construct(
        private readonly Config $config,
        private readonly Alternates $alternates,
        private readonly Policy $policy,
        private readonly \KramKit\SeoSuite\Model\Url\Address $addresses,
        private readonly \KramKit\SeoSuite\Model\Url\FriendlyLinks $friendly
    ) {
    }

    public function robots(array $ctx): string
    {
        $directive = $this->policy->pattern($ctx['path']);
        if ($directive !== '') {
            return $directive;
        }
        $action = self::action($ctx['type']);
        if ($action !== '') {
            $directive = $this->actionDirective($action);
            if ($directive !== '') {
                return $directive;
            }
        }
        if ($ctx['type'] === 'search' && $this->config->flag('indexing/search')) {
            return 'NOINDEX,FOLLOW';
        }
        if ($ctx['type'] === 'filtered') {
            $patterns = Rules::decode($this->config->value('indexing/filter_robots'), false);
            foreach (['specific', 'fallback'] as $pass) {
                foreach ($ctx['filters'] as $code => $selection) {
                    $key = $pass === 'specific' ? $code : '*';
                    if (str_contains((string) $selection, ',') && isset($patterns[$key . '[]'])) {
                        return $patterns[$key . '[]'];
                    }
                    if (isset($patterns[$key])) {
                        return $patterns[$key];
                    }
                }
            }
            $limit = (int) $this->config->value('indexing/threshold');
            if ($limit > 0 && count($ctx['filters']) >= $limit) {
                return 'NOINDEX,FOLLOW';
            }
            if ($this->config->flag('indexing/multiple')) {
                foreach ($ctx['filters'] as $value) {
                    if (str_contains((string) $value, ',')) {
                        return 'NOINDEX,FOLLOW';
                    }
                }
            }
        }
        return '';
    }

    public function actionDirective(string $action): string
    {
        $robots = Rules::decode($this->config->value('indexing/action_robots'), false)[$action] ?? '';
        return in_array($robots, ['NOINDEX,FOLLOW', 'NOINDEX,NOFOLLOW'], true) ? $robots : '';
    }

    public static function action(string $type): string
    {
        return match ($type) {
            'product' => 'catalog_product_view',
            'category', 'filtered' => 'catalog_category_view',
            'cms' => 'cms_page_view',
            'home' => 'cms_index_index',
            'search' => 'catalogsearch_result_index',
            default => ''
        };
    }

    public function apply(Head $head, Store $store, array $ctx, array $output): string
    {
        $robots = $output['robots'] ?? $this->robots($ctx);
        if ($robots !== '') {
            $head->setRobots($robots);
        }
        $decision = $this->decision($store, $ctx, $output, (string) $head->getRobots());
        $manage = $decision['manage'];
        $suppress = $decision['suppress'];
        $own = $ctx['url'];
        $target = $decision['canonical'] ?? $own;
        if ($manage || $suppress) {
            $this->remove($head, 'canonical');
            if (!$suppress) {
                $this->link($head, 'canonical', $target);
            }
        }
        if ($decision['links']) {
            $this->remove($head, 'alternate');
            foreach ($decision['links'] as $language => $href) {
                $this->link($head, 'alternate', $href, $language);
            }
        }
        if ($this->config->flag('indexing/adjacent') && $ctx['type'] === 'category' && $ctx['last'] > 1) {
            foreach (['prev' => -1, 'next' => 1] as $rel => $delta) {
                $this->remove($head, $rel);
                $p = $ctx['page'] + $delta;
                if ($p > 0 && $p <= $ctx['last']) {
                    $this->link($head, $rel, $this->addresses->format(
                        $this->friendly->rewrite($this->withQuery($own, [], $p), $store),
                        (int) $store->getId()
                    ));
                }
            }
        }
        return $manage && !$suppress ? $target : $own;
    }

    /** Shared by Magento Page and headless storefronts. */
    public function decision(
        Store $store,
        array $ctx,
        array $output,
        string $robots,
        bool $includeAlternates = true
    ): array {
        $id = (int) $store->getId();
        $own = $ctx['url'];
        $explicit = isset($output['canonical']);
        $manage = $explicit || ($ctx['type'] !== 'search' && $this->config->flag('indexing/canonical', $id));
        $noindex = str_contains(strtoupper($robots), 'NOINDEX');
        $suppress = $noindex && $this->config->flag('indexing/suppress', $id);
        foreach (preg_split('/\R/', $this->config->value('address/ignore', $id)) as $pattern) {
            if (trim($pattern) !== '' && fnmatch(trim($pattern), $ctx['path'])) {
                $suppress = true;
            }
        }
        $url = $manage ? ($output['canonical'] ?? $this->alternates->main($ctx, $store, $own)) : $own;
        if (str_starts_with($url, '/')) {
            $url = rtrim($ctx['base'], '/') . $url;
        }
        $query = [];
        if ($ctx['type'] === 'filtered' && !$explicit) {
            $multiple = array_filter($ctx['filters'], static fn($v) => str_contains((string) $v, ','));
            $mode = $this->config->value($multiple ? 'address/multiple' : 'address/filtered', $id);
            $suppress = $suppress || $mode === 'omit';
            if ($mode === 'self' || (in_array($mode, ['', 'inherit'], true) && $this->config->flag('indexing/self', $id))) {
                $query = $ctx['filters'];
                ksort($query);
            }
        }
        $target = $this->withQuery($url, $query, $this->config->flag('indexing/pager', $id) ? $ctx['page'] : 1);
        if (in_array($ctx['type'], ['category', 'filtered'], true) && !$explicit) {
            $target = $this->friendly->rewrite($target, $store);
        }
        $target = $this->addresses->format($target, $id);
        $canonical = $manage && !$suppress ? $target : null;
        $links = [];
        if ($includeAlternates && !$noindex && (!$canonical || $canonical === $this->addresses->format($own, $id))
            && $ctx['page'] === 1 && !in_array($ctx['type'], ['filtered','search'], true)) {
            $links = $this->alternates->links($ctx, $store, $own);
        }
        return compact('canonical', 'links', 'manage', 'suppress');
    }

    private function withQuery(string $url, array $values, int $page): string
    {
        if ($page > 1) {
            $values['p'] = $page;
        }
        return $url . ($values ? '?' . http_build_query($values, '', '&', PHP_QUERY_RFC3986) : '');
    }

    private function remove(Head $head, string $rel): void
    {
        $assets = $head->getAssetCollection();
        foreach ($assets->getGroups() as $group) {
            $attributes = $group->getProperty('attributes') ?? [];
            if (($attributes['rel'] ?? '') !== $rel || ($rel === 'alternate' && !isset($attributes['hreflang']))) {
                continue;
            }
            foreach (array_keys($group->getAll()) as $name) {
                $assets->remove($name);
            }
        }
    }

    private function link(Head $head, string $rel, string $url, string $language = ''): void
    {
        $attributes = ['rel' => $rel];
        if ($language !== '') {
            $attributes['hreflang'] = $language;
        }
        $head->addRemotePageAsset(
            htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $rel,
            ['attributes' => $attributes],
            'kramkit_seo_' . $rel . '_' . $language
        );
    }
}
