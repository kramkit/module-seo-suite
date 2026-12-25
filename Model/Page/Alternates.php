<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page;

use KramKit\SeoSuite\Model\Config;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Catalog\Model\ResourceModel\Product\Relation;
use KramKit\SeoSuite\Model\Url\Address;
use KramKit\SeoSuite\Model\Url\CmsHierarchy;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;

final class Alternates
{
    public function __construct(
        private readonly Config $config,
        private readonly Rules $rules,
        private readonly StoreManagerInterface $stores,
        private readonly ProductRepositoryInterface $products,
        private readonly CategoryRepositoryInterface $categories,
        private readonly GetPageByIdentifierInterface $pages,
        private readonly UrlFinderInterface $rewrites,
        private readonly Relation $parents,
        private readonly Address $addresses,
        private readonly CmsHierarchy $hierarchy,
        private readonly Policy $policy,
        private readonly \Magento\Framework\App\Config\ScopeConfigInterface $scope,
        private readonly ProductConditions $conditions,
        private readonly array $publicCatalog = []
    ) {
    }

    public function main(array $ctx, Store $current, string $own): string
    {
        $url = $this->mainUrl($ctx, $current, $own);
        return ($this->publicCatalog['links'] ?? null)?->afterMain($this, $url, $ctx, $current, $own) ?? $url;
    }

    private function mainUrl(array $ctx, Store $current, string $own): string
    {
        $id = (int) $current->getId();
        $code = $this->config->value('indexing/target_store', $id);
        $target = $code !== '' ? $this->store($code) : $current;
        if (!$target) {
            return $own;
        }
        $url = null;
        if ($ctx['type'] === 'product') {
            if ($this->config->flag('indexing/parent', $id)) {
                $types = array_map('trim', explode(',', $this->config->value('address/parents', $id) ?: 'configurable'));
                $parents = $this->parents->getRelationsByChildren([$ctx['id']])[$ctx['id']] ?? [];
                sort($parents, SORT_NUMERIC);
                foreach ($parents as $parent) {
                    $url = $this->locate(array_replace($ctx, ['id' => (int) $parent, 'parent_types' => $types]), $target);
                    if ($url) {
                        break;
                    }
                }
            }
            if (!$url && !in_array($this->config->value('address/product', $id), ['', 'root'], true)) {
                $url = $this->locate($ctx, $target);
            }
        }
        $url ??= $code === '' ? $own : ($this->locate($ctx, $target) ?? $own);
        $domain = $this->config->value('address/domain', $id);
        if ($domain !== '' && Rules::validUrl($domain, true, false)) {
            $base = $target->getBaseUrl(UrlInterface::URL_TYPE_LINK);
            if (str_starts_with($url, $base)) {
                $url = rtrim($domain, '/') . '/' . substr($url, strlen($base));
            }
        }
        return $url;
    }

    private function accepts(int $store, string $code, string $type): bool
    {
        $types = Rules::decode($this->config->value('address/language_types', $store), false);
        return !isset($types[$code]) || in_array($type, $types[$code], true);
    }

    public function links(array $ctx, Store $current, string $own): array
    {
        $links = $this->alternateLinks($ctx, $current, $own);
        return ($this->publicCatalog['links'] ?? null)?->afterLinks($this, $links, $ctx, $current) ?? $links;
    }

    private function alternateLinks(array $ctx, Store $current, string $own): array
    {
        $id = (int) $current->getId();
        if (!$this->accepts($id, $current->getCode(), $ctx['type'])) {
            return [];
        }
        foreach ($this->rules->groups($this->config->value('languages/groups', $id)) as $group) {
            if (in_array($own, $group, true) || in_array($this->addresses->format($own, $id), $group, true)) {
                return $group;
            }
        }
        $mapping = Rules::decode($this->config->value('languages/stores', $id), false);
        if (!in_array($current->getCode(), $mapping, true)) {
            return [];
        }
        $urls = [];
        $local = false;
        foreach ($mapping as $language => $code) {
            if (!is_string($code) || !preg_match('/^(?:[a-z]{2,3}(?:-[A-Z][a-z]{3})?(?:-[A-Z]{2})?|x-default)$/D', (string) $language)) {
                continue;
            }
            $store = $this->store($code);
            if (!$store || !$this->config->enabled((int) $store->getId()) || !$this->accepts($id, $code, $ctx['type'])) {
                continue;
            }
            if ($this->config->flag('languages/website') && $store->getWebsiteId() != $current->getWebsiteId()) {
                continue;
            }
            $self = $store->getId() == $current->getId();
            $url = $self ? $own : $this->locate($ctx, $store, $current);
            if ($url) {
                $urls[$language] = $this->addresses->format($url, (int) $store->getId());
                $local = $local || ($self && $language !== 'x-default');
            }
        }
        return $local && count(array_unique($urls)) > 1 ? $urls : [];
    }

    private function store(string $code): ?Store
    {
        try {
            $store = $this->stores->getStore($code);
            return $store->getId() && $store->getIsActive() ? $store : null;
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    private function locate(array $ctx, Store $store, ?Store $origin = null): ?string
    {
        $id = (int) $store->getId();
        $base = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK);
        try {
            switch ($ctx['type']) {
                case 'home':
                    if (!$origin) {
                        return $base;
                    }
                    $home = (string) $this->scope->getValue(
                        'web/default/cms_home_page',
                        \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
                        $id
                    );
                    $page = $this->pages->execute(explode('|', $home)[0], $id);
                    return $page->isActive() ? $this->translated($origin, $store, $page, 'home', $base, $base) : null;
                case 'cms':
                    $page = $this->pages->execute($ctx['identifier'], $id);
                    if (!$page->isActive() || ($this->config->flag('languages/cms_id') && $page->getId() != $ctx['id'])) {
                        return null;
                    }
                    $url = $base . $this->hierarchy->path((int) $page->getId(), (string) $page->getIdentifier(), $id);
                    return $origin ? $this->translated($origin, $store, $page, 'cms', $url, $base) : $url;
                case 'product':
                    $product = $this->products->getById($ctx['id'], false, $id);
                    if (
                        (isset($ctx['parent_types']) && !in_array($product->getTypeId(), $ctx['parent_types'], true))
                        || (int) $product->getStatus() !== 1
                        || (int) $product->getVisibility() === Visibility::VISIBILITY_NOT_VISIBLE
                        || !in_array($store->getWebsiteId(), $product->getWebsiteIds())
                    ) {
                        return null;
                    }
                    break;
                case 'category':
                    $category = $this->categories->get($ctx['id'], $id);
                    if (!$category->getIsActive() || !in_array($store->getRootCategoryId(), $category->getPathIds())) {
                        return null;
                    }
                    break;
                default:
                    return null;
            }
            $rewrites = $this->rewrites->findAllByData([
                'store_id' => $id, 'entity_type' => $ctx['type'], 'entity_id' => $ctx['id'],
                'redirect_type' => 0
            ]);
            $mode = $this->config->value('address/product', $id);
            $paths = [];
            $root = null;
            // The storefront-only metadata filter is absent in GraphQL and CLI areas.
            foreach ($rewrites as $rewrite) {
                $path = $rewrite->getRequestPath();
                if (!$path || !Rules::validUrl('/' . $path, false, true)) {
                    continue;
                }
                if (empty($rewrite->getMetadata()['category_id'])) {
                    $root ??= $path;
                } elseif ($ctx['type'] === 'product') {
                    $paths[] = $path;
                }
            }
            $choice = in_array($mode, ['longest','shortest','deepest','shallowest'], true)
                ? Address::choose($paths, $mode) : null;
            $choice ??= $root;
            if (!$choice) {
                return null;
            }
            $url = $base . ltrim($choice, '/');
            return $origin
                ? $this->translated($origin, $store, $product ?? $category, $ctx['type'], $url, $base)
                : $url;
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    private function translated(
        Store $origin,
        Store $store,
        \Magento\Framework\DataObject $entity,
        string $type,
        string $url,
        string $base
    ): ?string {
        $storeId = (int) $store->getId();
        $mapping = Rules::decode($this->config->value('languages/stores', $storeId), false);
        unset($mapping['x-default']);
        if (
            !$this->accepts($storeId, $origin->getCode(), $type) || !$this->accepts($storeId, $store->getCode(), $type)
            || !in_array($origin->getCode(), $mapping, true) || !in_array($store->getCode(), $mapping, true)
            || ($this->config->flag('languages/website', $storeId)
                && $store->getWebsiteId() != $origin->getWebsiteId())
        ) {
            return null;
        }
        $ctx = [
            'type' => $type, 'id' => (int) $entity->getId(), 'path' => '/' . substr($url, strlen($base)),
            'set' => (int) $entity->getData('attribute_set_id'), 'identifier' => $entity->getData('identifier'),
            'sku' => $type === 'product' ? (string) $entity->getData('sku') : null,
            'categories' => $type === 'product' ? array_map('intval', $entity->getCategoryIds())
                : ($type === 'category' ? [(int) $entity->getId()] : []),
            'filters' => []
        ];
        if ($type === 'product') {
            $ctx += $this->conditions->context($entity, $this->conditions->fields($storeId));
        }
        $canonical = (string) $entity->getData('kramkit_seo_canonical');
        if (
            !$this->policy->eligible(
                $ctx,
                $url,
                $base,
                $storeId,
                (string) $entity->getData('kramkit_seo_robots'),
                $canonical
            )
        ) {
            return null;
        }
        return Rules::validUrl($canonical, true, true) || $this->main($ctx, $store, $url) === $url ? $url : null;
    }
}
