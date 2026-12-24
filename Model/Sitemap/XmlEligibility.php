<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use KramKit\SeoSuite\Model\Page\Policy;
use KramKit\SeoSuite\Model\Page\ProductConditions;
use KramKit\SeoSuite\Model\Url\Address;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as Categories;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as Products;
use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Helper\Page as CmsPage;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as Pages;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;

class XmlEligibility
{
    private const ATTRIBUTES = ['kramkit_seo_robots', 'kramkit_seo_canonical', EntityExclusions::ATTRIBUTE];

    public function __construct(
        private readonly Policy $policy,
        private readonly Categories $categories,
        private readonly Products $products,
        private readonly Pages $pages,
        private readonly MetadataPool $metadata,
        private readonly ScopeConfigInterface $scope,
        private readonly StoreManagerInterface $stores,
        private readonly UrlFinderInterface $rewrites,
        private readonly Address $address,
        private readonly ProductConditions $conditions
    ) {
    }

    /** @param array<int, DataObject> $items @return array<int, DataObject> */
    public function catalog(Section $section, array $items, int $storeId): array
    {
        if ($items === []) {
            return [];
        }
        $ids = array_values(array_map(static fn (DataObject $item): int => (int) $item->getId(), $items));
        $entities = $this->entities($section, $ids, $storeId);
        $base = $this->base($storeId);
        $type = $section->entityType();

        return array_filter($items, function (DataObject $item) use ($entities, $type, $storeId, $base): bool {
            $entity = $entities[(int) $item->getId()] ?? null;
            return $entity !== null && $this->eligible($type, (string) $item->getUrl(), $base, $storeId, $entity);
        });
    }

    /**
     * Check manual paths and the homepage against recognizable catalog routes, CMS pages and the store rules.
     *
     * @param array<int|string, string> $paths
     * @return array<int|string, string>
     */
    public function standalone(array $paths, int $storeId): array
    {
        if ($paths === []) {
            return [];
        }
        $base = $this->base($storeId);
        $allowed = [];
        foreach (array_chunk($paths, 100, true) as $chunk) {
            $profiles = $this->standaloneEntities($chunk, $storeId);
            foreach ($chunk as $key => $path) {
                [$type, $entity] = $profiles[$key] ?? [$path === '' ? 'home' : 'extra', null];
                if ($this->eligible($type, $path, $base, $storeId, $entity)) {
                    $allowed[$key] = $path;
                }
            }
        }
        return $allowed;
    }

    private function eligible(string $type, string $path, string $base, int $storeId, ?DataObject $entity): bool
    {
        if (in_array('xml', explode(',', (string) $entity?->getData(EntityExclusions::ATTRIBUTE)), true)) {
            return false;
        }

        $id = (int) $entity?->getId();
        $path = '/' . ltrim($path, '/');
        $context = [
            'type' => $type,
            'id' => $id,
            'path' => $path,
            'set' => (int) $entity?->getData('attribute_set_id'),
            'sku' => $type === 'product' ? (string) $entity?->getData('sku') : null,
            'categories' => match ($type) {
                'product' => $entity === null ? [] : array_map('intval', (array) $entity->getData('category_ids')),
                'category' => $id > 0 ? [$id] : [],
                default => [],
            },
            'filters' => [],
        ];
        if ($type === 'product' && $entity !== null) {
            $context += $this->conditions->context($entity, $this->conditions->fields($storeId));
        }
        $baseWithSlash = rtrim($base, '/') . '/';
        $url = $type === 'home' ? $this->address->format($baseWithSlash, $storeId)
            : $baseWithSlash . $this->address->format(ltrim($path, '/'), $storeId);
        return $this->policy->eligible(
            $context,
            $url,
            $base,
            $storeId,
            (string) $entity?->getData('kramkit_seo_robots'),
            (string) $entity?->getData('kramkit_seo_canonical')
        );
    }

    /** @return array<int, DataObject> */
    private function entities(Section $section, array $ids, int $storeId): array
    {
        if ($ids === []) {
            return [];
        }
        if ($section === Section::Pages) {
            return $this->cmsPages($storeId, $ids, []);
        }
        $product = $section === Section::Products;
        $fields = $product ? $this->conditions->fields($storeId) : ['attributes' => [], 'price' => false];
        $attributes = $product ? [...self::ATTRIBUTES, 'sku', ...array_keys($fields['attributes'])] : self::ATTRIBUTES;
        $collection = ($section === Section::Products ? $this->products->create() : $this->categories->create())
            ->setStoreId($storeId)
            ->addAttributeToSelect($attributes)
            ->addFieldToFilter('entity_id', ['in' => $ids])
            ->load();
        if ($product) {
            $collection->addCategoryIds();
        }
        $items = $collection->getItems();
        if ($fields['price']) {
            $prices = $this->conditions->prices(array_keys($items), $storeId);
            foreach ($items as $id => $entity) {
                $entity->setData('price', $prices[$id] ?? null);
            }
        }
        return $items;
    }

    /** @return array<int|string, array{string, DataObject}> */
    private function standaloneEntities(array $paths, int $storeId): array
    {
        $references = $this->rewriteReferences($paths, $storeId);
        $profiles = [];
        foreach ([Section::Products, Section::Categories] as $section) {
            $referencesForType = $references[$section->entityType()] ?? [];
            $entities = $this->entities($section, array_unique(array_values($referencesForType)), $storeId);
            foreach ($referencesForType as $key => $id) {
                if (isset($entities[$id])) {
                    $profiles[$key] = [$section->entityType(), $entities[$id]];
                }
            }
        }

        $cmsIds = $references['cms'] ?? [];
        $identifiers = array_diff_key($paths, $profiles, $cmsIds);
        if (array_key_exists('', $identifiers)) {
            $homeIdentifier = $this->scope->getValue(CmsPage::XML_PATH_HOME_PAGE, ScopeInterface::SCOPE_STORE, $storeId);
            $homeIdentifier = explode('|', (string) $homeIdentifier, 2)[0];
            if (ctype_digit($homeIdentifier)) {
                $cmsIds[''] = (int) $homeIdentifier;
                unset($identifiers['']);
            } else {
                $identifiers[''] = $homeIdentifier;
            }
        }
        $identifiers = array_filter($identifiers, static fn (string $path): bool => $path !== '');
        $lookup = array_values($identifiers);
        $cms = $this->cmsPages(
            $storeId,
            array_unique(array_values($cmsIds)),
            array_unique([...$lookup, ...array_map(static fn (string $id): string => rtrim($id, '/'), $lookup)])
        );

        $cmsByIdentifier = [];
        foreach ($cms as $page) {
            $identifier = (string) $page->getIdentifier();
            $assigned = in_array($storeId, array_map('intval', $page->getStores()), true);
            foreach (array_unique([$identifier, $this->address->format($identifier, $storeId)]) as $key) {
                if (!isset($cmsByIdentifier[$key]) || $assigned) {
                    $cmsByIdentifier[$key] = $page;
                }
            }
        }
        foreach ($cmsIds as $key => $id) {
            if (isset($cms[$id])) {
                $profiles[$key] = [$key === '' ? 'home' : 'cms', $cms[$id]];
            }
        }
        foreach ($identifiers as $key => $identifier) {
            if (isset($cmsByIdentifier[$identifier])) {
                $profiles[$key] = [$key === '' ? 'home' : 'cms', $cmsByIdentifier[$identifier]];
            }
        }
        return $profiles;
    }

    private function rewriteReferences(array $paths, int $storeId): array
    {
        $addresses = array_filter($paths, static fn (string $path): bool => $path !== '');
        if ($addresses === []) {
            return [];
        }
        $references = [];
        $lookup = array_values($addresses);
        $requestPaths = array_unique([
            ...$lookup,
            ...array_map(static fn (string $path): string => rtrim($path, '/'), $lookup),
            ...array_map(static fn (string $path): string => rtrim($path, '/') . '/', $lookup),
        ]);
        $rewrites = $this->rewrites->findAllByData([
            'request_path' => $requestPaths,
            'store_id' => $storeId,
            'redirect_type' => 0,
            'entity_type' => ['product', 'category', 'cms-page', 'cms'],
        ]);
        foreach ($rewrites as $rewrite) {
            $key = Paths::key($this->address->format((string) $rewrite->getRequestPath(), $storeId));
            if (isset($addresses[$key])) {
                $type = $rewrite->getEntityType() === 'cms-page' ? 'cms' : $rewrite->getEntityType();
                $references[$type][$key] = (int) $rewrite->getEntityId();
                unset($addresses[$key]);
            }
        }
        foreach ($addresses as $key => $address) {
            if (preg_match('~^catalog/(product|category)/view/id/([1-9][0-9]*)/?$~D', $address, $match)) {
                $references[$match[1]][$key] = (int) $match[2];
            } elseif (preg_match('~^cms/page/view/page_id/([1-9][0-9]*)/?$~D', $address, $match)) {
                $references['cms'][$key] = (int) $match[1];
            }
        }
        return $references;
    }

    /** @return array<int, \Magento\Cms\Model\Page> */
    private function cmsPages(int $storeId, array $ids, array $identifiers): array
    {
        if ($ids === [] && $identifiers === []) {
            return [];
        }

        $linkField = $this->metadata->getMetadata(PageInterface::class)->getLinkField();
        $collection = $this->pages->create()
            ->addFieldToSelect(array_unique(['page_id', $linkField, 'identifier', ...self::ATTRIBUTES]))
            ->addStoreFilter($storeId)
            ->addFieldToFilter('is_active', 1);
        if ($ids === []) {
            $collection->addFieldToFilter('identifier', ['in' => $identifiers]);
        } elseif ($identifiers === []) {
            $collection->addFieldToFilter('page_id', ['in' => $ids]);
        } else {
            $collection->addFieldToFilter(['page_id', 'identifier'], [['in' => $ids], ['in' => $identifiers]]);
        }
        return $collection->getItems();
    }

    private function base(int $storeId): string
    {
        $store = $this->stores->getStore($storeId);
        return rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_LINK, $store->isUrlSecure()), '/') . '/';
    }
}
