<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Draft;

use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\EntityData;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

final class Catalog
{
    public function __construct(
        private readonly Source $source,
        private readonly StoreManagerInterface $stores,
        private readonly ProductRepositoryInterface $products,
        private readonly CategoryRepositoryInterface $categories,
        private readonly CategoryFactory $categoryFactory,
        private readonly CategoryResource $categoryResource,
        private readonly Config $config,
        private readonly EntityData $attributes
    ) {
    }

    public function load(array $row, bool $lock = false): array
    {
        $store = $this->stores->getStore((int) $row['store_id']);
        $id = (int) $row['entity_id'];
        $storeId = (int) $store->getId();
        $type = $row['entity_type'];
        $field = $row['field'];
        if (
            !$storeId || !$store->getIsActive() || !Editorial::supports($type, $field)
            || $id <= 0 || !$this->source->read($store, $type, [$id], true, $lock)->valid()
        ) {
            throw new LocalizedException(__('Choose a public product or category in the selected store.'));
        }
        if ($type === 'product') {
            $entity = $this->products->getById($id, false, $storeId, true);
        } else {
            $entity = $this->categoryFactory->create()->setStoreId($storeId);
            $this->categoryResource->load($entity, $id);
        }
        if (!$entity->getId()) {
            throw new LocalizedException(__('Choose a public product or category in the selected store.'));
        }
        $code = $field === 'meta_keywords' && $type === 'product' ? 'meta_keyword' : $field;
        if ($field === 'h1') {
            $code = 'kramkit_seo_heading';
        }
        return [$entity, $code, (string) $entity->getData($code)];
    }

    public function facts(array $row): array
    {
        [$entity, , $current] = $this->load($row);
        if ($row['source_text'] !== $current) {
            throw new LocalizedException(__('The original text changed. Create a new draft.'));
        }
        $facts = ['name' => $entity->getName()];
        if ($row['operation'] === 'improve') {
            $facts['existing'] = $current;
        }
        $fields = $this->config->value('draft/attributes', (int) $row['store_id']);
        foreach (array_filter(array_map('trim', explode(',', $fields))) as $code) {
            if (in_array($code, ['description', 'short_description', 'meta_title', 'meta_description'], true)) {
                $facts[$code] = (string) $entity->getData($code);
            } elseif ($entity instanceof Product && preg_match('/^[a-z][a-z0-9_]*$/D', $code)) {
                $facts[$code] = $this->attributes->attribute($entity, $code);
            }
        }
        return array_filter($facts);
    }

    public function apply(array $row, string $value): void
    {
        $previousStore = $this->stores->getStore()->getId();
        $this->stores->setCurrentStore((int) $row['store_id']);
        try {
            [$entity, $code, $current] = $this->load($row, true);
            if ($current !== $row['source_text']) {
                throw new LocalizedException(__('The original text changed. Create a new draft.'));
            }
            $attribute = $entity->getResource()->getAttribute($code);
            if (!$attribute || !$attribute->getId() || !$attribute->isScopeStore()) {
                throw new LocalizedException(__('This field cannot be published for a single store view.'));
            }

            $entity->setData($code, $value);
            if ($entity instanceof Product) {
                $this->products->save($entity);
            } else {
                $this->categories->save($entity);
            }

            [, , $saved] = $this->load($row);
            if ($saved !== $value) {
                throw new LocalizedException(__('Magento could not save the selected text in this store view.'));
            }
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }
    }
}
