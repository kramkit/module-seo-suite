<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

use KramKit\SeoSuite\Model\Page\ProductConditions;
use KramKit\SeoSuite\Model\Sitemap\Availability;
use KramKit\SeoSuite\Model\Sitemap\EntityExclusions;
use KramKit\SeoSuite\Model\Sitemap\EntityIds;
use KramKit\SeoSuite\Model\Sitemap\Listing;
use KramKit\SeoSuite\Model\Sitemap\ManualLinks;
use KramKit\SeoSuite\Model\Sitemap\Section;
use Magento\Catalog\Model\Product\Media\Config as MediaConfig;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;

class Collector
{
    private const BATCH_SIZE = 100;

    public function __construct(
        private readonly Listing $catalog,
        private readonly Settings $settings,
        private readonly ManualLinks $links,
        private readonly Availability $availability,
        private readonly MediaConfig $media,
        private readonly UrlInterface $url,
        private readonly \KramKit\SeoSuite\Model\Url\CmsHierarchy $hierarchy,
        private readonly \KramKit\SeoSuite\Model\Url\Address $addresses,
        private readonly \KramKit\SeoSuite\Model\Page\EntityData $attributes,
        private readonly \KramKit\SeoSuite\Model\Page\Policy $policy,
        private readonly \KramKit\SeoSuite\Model\Page\Alternates $alternates,
        private readonly \KramKit\SeoSuite\Model\Config $config,
        private readonly ProductConditions $conditions
    ) {
    }

    /** @return array<string, list<array<string, mixed>>> */
    public function get(Store $store): array
    {
        $storeId = (int) $store->getId();
        $result = [];
        if (!$this->settings->flag('links_only', $storeId)) {
            foreach (Section::cases() as $section) {
                if ($this->settings->value($section->value, $storeId) !== '0') {
                    $result[$section->value] = $this->collect($section, $store);
                }
            }
        }
        $result['links'] = $this->links->get($this->settings->value('links', $storeId), $storeId);
        return $result;
    }

    /** @return list<array<string, mixed>> */
    private function collect(Section $section, Store $store): array
    {
        $storeId = (int) $store->getId();
        $exclude = EntityIds::parse($this->settings->value('exclude_' . $section->value, $storeId));
        $full = $this->settings->enabled($storeId, Document::Full);
        $onlySalable = $section === Section::Products && $this->settings->flag('only_salable', $storeId);
        $withAvailability = $full && $section === Section::Products && $this->settings->flag('full_availability', $storeId);
        $withSku = $full && $this->settings->flag('full_sku', $storeId);
        $withImage = $full && $this->settings->flag('full_image', $storeId);
        $withPrice = $full && $this->settings->flag('full_price', $storeId);
        $primaryKey = $section === Section::Pages ? 'page_id' : 'entity_id';
        $lastId = 0;
        $output = [];
        $max = $this->settings->value('limit_' . $section->value, $storeId);
        $limit = $max === '' ? $this->settings->limit($storeId) : min(50000, (int) $max);
        if ($limit <= 0) {
            return [];
        }
        $page = 1;
        $order = $this->settings->value('order', $storeId);
        $categoryLabels = $this->settings->flag('category_labels', $storeId);
        $stockLabel = trim($this->settings->value('stock_label', $storeId));
        $codes = $full ? array_filter(array_map('trim', explode(',', $this->settings->value('attributes', $storeId)))) : [];
        $names = [];
        $base = Publisher::baseUrl($store);
        $fields = $section === Section::Products ? $this->conditions->fields($storeId)
            : ['attributes' => [], 'price' => false];
        if ($section === Section::Products && $categoryLabels) {
            foreach ($this->catalog->categoryCollection($storeId, (int) $store->getRootCategoryId()) as $category) {
                $names[(int) $category->getId()] = (string) $category->getName();
            }
        }

        do {
            $collection = match ($section) {
                Section::Categories => $this->catalog->categoryCollection($storeId, (int) $store->getRootCategoryId())
                    ->addAttributeToSelect(['meta_description', 'description', 'kramkit_seo_canonical', 'kramkit_seo_robots'])
                    ->addAttributeToSort('entity_id', 'ASC'),
                Section::Products => $this->catalog->productCollection($storeId)
                    ->addAttributeToSelect(['sku', 'meta_description', 'short_description', 'description', 'image',
                        'kramkit_seo_canonical', 'kramkit_seo_robots', ...array_keys($fields['attributes'])])
                    ->addUrlRewrite(),
                Section::Pages => $this->catalog->pageCollection($storeId)->setOrder('page_id', 'ASC'),
            };
            if ($section === Section::Products) {
                if ($order === 'name') {
                    $collection->addAttributeToSort('name', 'ASC');
                }
                $collection->addAttributeToSort('entity_id', $order === 'new' ? 'DESC' : 'ASC');
                foreach ($codes as $code) {
                    $attribute = $collection->getResource()->getAttribute($code);
                    if ($attribute && $attribute->getIsVisibleOnFront()) {
                        $collection->addAttributeToSelect($code);
                    }
                }
            }
            if ($section === Section::Products && $withPrice) {
                $collection->addPriceData(GroupInterface::NOT_LOGGED_IN_ID, (int) $store->getWebsiteId());
            }
            EntityExclusions::apply($collection, 'llms');
            if ($exclude !== []) {
                $collection->addFieldToFilter($primaryKey, ['nin' => $exclude]);
            }
            $items = $collection->setCurPage($page++)
                ->setPageSize(self::BATCH_SIZE)
                ->getItems();
            if ($section === Section::Pages) {
                $this->hierarchy->preload(array_keys($items), $storeId);
            } elseif ($section === Section::Products) {
                $collection->addCategoryIds();
            }
            $prices = $fields['price'] ? $this->conditions->prices(array_keys($items), $storeId) : [];
            $salable = $onlySalable || $withAvailability || ($section === Section::Products && $stockLabel !== '')
                ? $this->availability->forProducts(array_map('intval', array_values(array_keys($items))), $storeId)
                : [];

            foreach ($items as $item) {
                $lastId = (int) $item->getId();
                if ($onlySalable && !($salable[$lastId] ?? false)) {
                    continue;
                }
                if ($section === Section::Pages) {
                    $entry = [
                        'title' => $item->getTitle(),
                        'url' => $this->url->getUrl('', ['_direct' => $this->hierarchy->path($lastId, (string) $item->getIdentifier(), $storeId), '_nosid' => true]),
                        'summary' => $item->getMetaDescription() ?: $item->getContent(),
                    ];
                } elseif ($section === Section::Categories) {
                    $entry = [
                        'title' => $item->getName(),
                        'url' => $item->getUrl(),
                        'summary' => $item->getMetaDescription() ?: $item->getDescription(),
                    ];
                } else {
                    $entry = [
                        'title' => $item->getName(),
                        'url' => $item->getUrlModel()->getUrl($item, ['_ignore_category' => true, '_nosid' => true]),
                        'summary' => $item->getMetaDescription() ?: $item->getShortDescription() ?: $item->getDescription(),
                    ];
                    if ($stockLabel !== '' && !($salable[$lastId] ?? false)) {
                        $entry['title'] .= ' ' . $stockLabel;
                    }
                    if ($categoryLabels) {
                        $entry['details']['Categories'] = implode(', ', array_intersect_key(
                            $names,
                            array_flip($item->getCategoryIds())
                        ));
                    }
                    foreach ($codes as $code) {
                        $value = $this->attributes->attribute($item, $code);
                        if ($value !== '') {
                            $entry['details'][$code] = $value;
                        }
                    }
                    if ($withSku) {
                        $entry['SKU'] = $item->getSku();
                    }
                    if ($withPrice && $item->getData('min_price') !== null) {
                        $entry['Price from'] = $store->getBaseCurrencyCode() . ' '
                            . number_format((float) $item->getData('min_price'), 2, '.', '');
                    }
                    if ($withAvailability) {
                        $entry['Availability'] = ($salable[$lastId] ?? false) ? 'In stock' : 'Out of stock';
                    }
                    if ($withImage && $item->getImage() && $item->getImage() !== 'no_selection') {
                        $entry['Image'] = $this->media->getMediaUrl($item->getImage());
                    }
                }
                $ctx = [
                    'id' => $lastId, 'type' => $section->entityType(), 'identifier' => $item->getData('identifier'),
                    'path' => '/' . ltrim(substr((string) $entry['url'], strlen($base)), '/'),
                    'set' => (int) $item->getData('attribute_set_id'), 'filters' => [],
                    'sku' => $section === Section::Products ? (string) $item->getSku() : null,
                    'categories' => $section === Section::Categories ? [$lastId] : array_map('intval', (array) $item->getData('category_ids'))
                ];
                if ($section === Section::Products) {
                    $ctx += $this->conditions->context($item, $fields, $prices);
                }
                if (!$this->policy->eligible(
                    $ctx, $entry['url'], $base, $storeId, (string) $item->getData('kramkit_seo_robots'),
                    (string) $item->getData('kramkit_seo_canonical')
                )) {
                    continue;
                }
                if ($this->config->value('indexing/target_store', $storeId)
                    || $this->config->flag('indexing/parent', $storeId)
                    || $this->config->value('address/domain', $storeId)
                    || $this->config->value('address/product', $storeId)) {
                    $entry['url'] = $this->alternates->main($ctx, $store, $entry['url']);
                }
                $entry['url'] = $this->addresses->format($entry['url'], $storeId);
                if ($section !== Section::Pages) {
                    $fallback = (string) $entry['summary'];
                    foreach (['' => 'summary', 'full_' => 'full_summary'] as $prefix => $key) {
                        $field = $this->settings->value($prefix . $ctx['type'] . '_source', $storeId);
                        $entry[$key] = match ($field) {
                            'none' => '',
                            'description', 'short_description', 'meta_description' =>
                                (string) ($item->getData($field) ?: ($this->settings->flag('fallback', $storeId) ? $fallback : '')),
                            default => $fallback
                        };
                    }
                }
                $output[] = $entry;
                if (count($output) === $limit) {
                    break 2;
                }
            }
        } while (count($items) === self::BATCH_SIZE);

        return $output;
    }
}
