<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Impact;

use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Bulk\Paths;
use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\EntityData;
use KramKit\SeoSuite\Model\Page\ProductConditions;
use KramKit\SeoSuite\Model\Page\Text;
use KramKit\SeoSuite\Model\Url\CmsHierarchy;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as Categories;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as Products;
use Magento\Cms\Model\Page;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as Pages;
use Magento\Framework\DataObject;
use Magento\Store\Model\Store;

final class Catalog
{
    private const SIZE = 120;

    public function __construct(
        private readonly Source $source,
        private readonly Products $products,
        private readonly Categories $categories,
        private readonly Pages $pages,
        private readonly Config $config,
        private readonly ProductConditions $conditions,
        private readonly EntityData $data,
        private readonly Composer $composer,
        private readonly Paths $paths,
        private readonly CmsHierarchy $hierarchy
    ) {
    }

    public function location(DataObject $entity, array $record, int $storeId): array
    {
        $type = $record['entity_type'];
        $id = (int) $record['entity_id'];
        $path = (string) $record['request_path'];
        if ($entity instanceof Page) {
            $type = $this->paths->cmsType($entity, $storeId);
            $path = $type === 'home' ? '' : $this->hierarchy->path($id, $path, $storeId);
        } elseif ($path === '') {
            $path = 'catalog/' . $type . '/view/id/' . $id . '/';
        }
        return [$type, '/' . ltrim($path, '/')];
    }

    /** Resolve the exact draft fields in bounded EAV collections, independently of the displayed page. */
    public function chunk(Store $store, string $kind, int $after, string $draft, array $rules, int $scanId): array
    {
        $records = [];
        $more = false;
        foreach ($this->source->read($store, $kind, [], true, false, $after, self::SIZE + 1) as $record) {
            if (count($records) === self::SIZE) {
                $more = true;
                break;
            }
            $records[$record['entity_id']] = $record;
        }
        if (!$records) {
            return ['values' => [], 'checked' => 0, 'next' => 0];
        }
        $values = [];
        foreach ($this->resolveBatch($store, $kind, $records, $draft, $rules) as $page) {
            $id = $page['record']['entity_id'];
            $fields = $page['fields'];
            $path = $page['path'];
            foreach ($fields as $field => $value) {
                $digest = Comparison::digest($scanId, $field, $value);
                if ($digest !== null) {
                    $values[] = [
                        'scan_id' => $scanId, 'entity_type' => $kind, 'entity_id' => $id,
                        'field_name' => $field, 'digest' => $digest, 'request_path' => $path,
                        'sample' => mb_strlen($value) > 160 ? mb_substr($value, 0, 159) . '…' : $value,
                    ];
                }
            }
        }
        return ['values' => $values, 'checked' => count($records), 'next' => $more ? array_key_last($records) : 0];
    }

    /** Reuse the comparison resolver across the complete store without retaining EAV models. */
    public function pages(
        Store $store,
        string $draft,
        array $rules,
        ?string $only = null,
        int $after = 0
    ): \Generator {
        foreach ($only === null ? ['product', 'category', 'cms'] : [$only] as $kind) {
            $records = [];
            foreach ($this->source->read($store, $kind, [], true, false, $after, self::SIZE) as $record) {
                $records[$record['entity_id']] = $record;
                if (count($records) === self::SIZE) {
                    yield from $this->resolveBatch($store, $kind, $records, $draft, $rules);
                    $records = [];
                }
            }
            if ($records) {
                yield from $this->resolveBatch($store, $kind, $records, $draft, $rules);
            }
        }
    }

    private function resolveBatch(Store $store, string $kind, array $records, string $draft, array $rules): \Generator
    {
        $storeId = (int) $store->getId();
        $items = $this->load($storeId, $kind, array_keys($records), $draft);
        foreach ($records as $id => $record) {
            $entity = $items[$id] ?? throw new ScanExpired();
            [$type, $path] = $this->location($entity, $record, $storeId);
            [$ctx, $data, $original] = $this->data->build($entity, $store, $type, $path, $draft);
            $result = $this->composer->explain($ctx, $data, $original, $storeId, $rules)['output'];
            $fields = self::metadata($entity, $original, $data, $result);
            yield compact('record', 'type', 'path', 'data', 'original', 'fields', 'result', 'ctx');
        }
    }

    public static function metadata(DataObject $entity, array $original, array $data, array $output): array
    {
        $custom = $entity->getData('kramkit_seo_heading');
        return [
            'title' => $output['title'] ?? Text::clean((string) ($original['title'] ?: $data['name'])),
            'description' => $output['description'] ?? Text::clean((string) $original['description']),
            'h1' => $custom ? Text::clean((string) $custom)
                : ($output['h1'] ?? (string) ($original['h1'] ?: $data['name'])),
        ];
    }

    private function load(int $storeId, string $kind, array $ids, string $draft): array
    {
        if ($kind === 'cms') {
            return $this->pages->create()->addFieldToFilter('page_id', ['in' => $ids])->getItems();
        }
        $product = $kind === 'product';
        $collection = ($product ? $this->products : $this->categories)->create()->setStoreId($storeId);
        $codes = ['name', 'url_key', 'meta_title', 'meta_description', 'kramkit_seo_heading'];
        $templates = $draft;
        foreach (['title', 'description', 'h1', 'keywords'] as $field) {
            $templates .= ' ' . $this->config->value($kind . '/' . $field, $storeId);
        }
        foreach (['description', 'meta_keywords', 'short_description'] as $token) {
            if (($product || $token !== 'short_description') && preg_match('/(?<=[{|])' . $token . '(?=[|}])/', $templates)) {
                $codes[] = $product && $token === 'meta_keywords' ? 'meta_keyword' : $token;
            }
        }
        if ($product) {
            $fields = $this->conditions->fields($storeId, $draft);
            $codes = [...$codes, 'sku', ...array_keys($fields['attributes'])];
            preg_match_all('/attr\.([a-z][a-z0-9_]*)/', $templates, $matches);
            foreach (array_unique($matches[1]) as $code) {
                $attribute = $collection->getResource()->getAttribute($code);
                if ($attribute && $attribute->getIsVisibleOnFront()) {
                    $codes[] = $code;
                }
            }
            if (preg_match('/(?<=[{|])price(?=[|}])/', $templates)) {
                array_push($codes, 'price', 'special_price', 'special_from_date', 'special_to_date', 'tax_class_id');
            }
        }
        $collection->addAttributeToSelect(array_unique($codes))->addFieldToFilter('entity_id', ['in' => $ids]);
        $collection->load();
        if ($product) {
            $collection->addCategoryIds();
        }
        $items = $collection->getItems();
        if ($product && $fields['price']) {
            $prices = $this->conditions->prices($ids, $storeId);
            foreach ($items as $id => $entity) {
                $entity->setData('price', $prices[$id] ?? null);
            }
        }
        return $items;
    }
}
