<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Generator;
use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Url\Address;
use KramKit\SeoSuite\Model\Url\CmsHierarchy;
use Magento\Framework\DataObject;
use Magento\Sitemap\Model\ResourceModel\Catalog\Batch\Product as BatchProduct;
use Magento\Sitemap\Model\ResourceModel\Catalog\Category;
use Magento\Sitemap\Model\ResourceModel\Catalog\Product;
use Magento\Sitemap\Model\ResourceModel\Cms\Page;

class XmlResources
{
    private const CHUNK_SIZE = 100;

    public function __construct(
        private readonly Config $config,
        private readonly Availability $availability,
        private readonly XmlEligibility $eligibility,
        private readonly Address $address,
        private readonly CmsHierarchy $cmsHierarchy
    ) {
    }

    public function afterGetCollection(
        Category|Product|Page|BatchProduct $subject,
        array|Generator|false $items,
        $storeId
    ): array|Generator|false {
        $storeId = (int) $storeId;
        if ($items === false || !$this->config->enabled($storeId) || !$this->config->flag('sitemap/xml', $storeId)) {
            return $items;
        }

        $section = match (true) {
            $subject instanceof Category => Section::Categories,
            $subject instanceof Page => Section::Pages,
            default => Section::Products,
        };
        $excluded = array_fill_keys(
            EntityIds::parse($this->config->value('sitemap/xml_exclude_' . $section->value, $storeId)),
            true
        );
        $onlySalable = $section === Section::Products
            && $this->config->flag('sitemap/xml_only_salable', $storeId);
        if ($items instanceof Generator) {
            return $this->filterBatch($items, $excluded, $onlySalable, $storeId);
        }

        $selected = [];
        foreach (array_chunk(array_diff_key($items, $excluded), self::CHUNK_SIZE, true) as $chunk) {
            $selected += $this->select($section, $chunk, $onlySalable, $storeId);
        }
        return $selected;
    }

    private function filterBatch(Generator $items, array $excluded, bool $onlySalable, int $storeId): Generator
    {
        $buffer = [];
        foreach ($items as $item) {
            $id = (int) $item->getId();
            if (isset($excluded[$id])) {
                continue;
            }
            $buffer[$id] = $item;
            if (count($buffer) === self::CHUNK_SIZE) {
                yield from $this->select(Section::Products, $buffer, $onlySalable, $storeId);
                $buffer = [];
            }
        }
        if ($buffer !== []) {
            yield from $this->select(Section::Products, $buffer, $onlySalable, $storeId);
        }
    }

    /** @param array<int, DataObject> $items @return array<int, DataObject> */
    private function select(Section $section, array $items, bool $onlySalable, int $storeId): array
    {
        if ($section === Section::Pages) {
            $this->cmsHierarchy->preload(array_keys($items), $storeId);
            foreach ($items as $item) {
                $item->setUrl($this->cmsHierarchy->path((int) $item->getId(), (string) $item->getUrl(), $storeId));
            }
        }
        $selected = $this->eligibility->catalog($section, $items, $storeId);
        if ($onlySalable) {
            $selected = array_intersect_key(
                $selected,
                array_filter($this->availability->forProducts(array_keys($selected), $storeId))
            );
        }
        foreach ($selected as $item) {
            $item->setUrl($this->address->format((string) $item->getUrl(), $storeId));
        }
        return $selected;
    }
}
