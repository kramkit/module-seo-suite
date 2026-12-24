<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page;

use KramKit\SeoSuite\Model\Config;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Cms\Model\Page;
use Magento\Store\Model\Store;

final class EntityData
{
    public function __construct(
        private readonly Config $config,
        private readonly ProductConditions $conditions
    ) {
    }

    public function build(
        Product|Category|Page $entity,
        Store $store,
        string $type,
        string $path,
        ?string $ruleSource = null
    ): array {
        $id = (int) $entity->getId();
        $product = $entity instanceof Product;
        $category = $entity instanceof Category;
        $cms = $entity instanceof Page;
        $original = [
            'title' => $entity->getMetaTitle(),
            'description' => $entity->getMetaDescription(),
            'keywords' => !$product ? $entity->getMetaKeywords() : $entity->getMetaKeyword(),
            'h1' => $cms ? $entity->getContentHeading() : $entity->getData('kramkit_seo_heading'),
            'body' => $cms ? $entity->getContent() : $entity->getDescription(),
            'short' => $product ? $entity->getShortDescription() : '',
            'url_key' => $cms ? $entity->getIdentifier() : $entity->getUrlKey(),
            'alt' => $product ? $entity->getImageLabel() : ''
        ];
        $context = [
            'type' => $type, 'id' => $id, 'path' => $path,
            'set' => (int) $entity->getData('attribute_set_id'),
            'sku' => $product ? (string) $entity->getSku() : null,
            'categories' => $product ? array_map('intval', $entity->getCategoryIds()) : ($category ? [$id] : []),
            'filters' => []
        ];
        $data = [
            'id' => $id, 'name' => $cms ? $entity->getTitle() : $entity->getName(),
            'store' => $store->getName(), 'website' => $store->getWebsite()->getName(),
            'currency' => $store->getCurrentCurrencyCode(),
            'sku' => $product ? $entity->getSku() : '', 'category' => $category ? $entity->getName() : '',
            'meta_title' => $original['title'], 'meta_description' => $original['description'],
            'meta_keywords' => $original['keywords'], 'description' => $original['body'],
            'short_description' => $original['short'], 'url_key' => $original['url_key']
        ];
        $storeId = (int) $store->getId();
        $rules = $ruleSource ?? $this->config->value('general/rules', $storeId);
        $templates = $rules;
        foreach (['title', 'description', 'h1', 'keywords'] as $field) {
            $templates .= ' ' . $this->config->value($type . '/' . $field, $storeId);
        }
        if ($product) {
            $context += $this->conditions->context($entity, $this->conditions->fields($storeId, $rules));
            if (preg_match('/(?<=[{|])price(?=[|}])/', $templates)) {
                $data['price'] = $entity->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
            }
            preg_match_all('/attr\.([a-z][a-z0-9_]*)/', $templates, $matches);
            foreach (array_unique($matches[1]) as $code) {
                $data['attr.' . $code] = $this->attribute($entity, $code);
            }
        }
        if (($product || $category) && preg_match('/(?<=[{|])(?:path|category)(?=[|}])/', $templates)) {
            $branch = $category ? $entity : $this->category($entity, $store);
            if ($branch) {
                $data['category'] = $branch->getName();
                $names = [];
                foreach ($branch->getParentCategories() as $node) {
                    if ((int) $node->getLevel() > 1) {
                        $names[(int) $node->getId()] = $node->getName();
                    }
                }
                $names[(int) $branch->getId()] = $branch->getName();
                $ordered = [];
                foreach ($branch->getPathIds() as $nodeId) {
                    if (isset($names[$nodeId])) {
                        $ordered[] = $names[$nodeId];
                    }
                }
                $data['path'] = implode(' / ', $ordered);
            }
        }
        return [$context, $data, $original];
    }

    public function attribute(Product $product, string $code): string
    {
        $attribute = $product->getResource()->getAttribute($code);
        if (!$attribute || !$attribute->getIsVisibleOnFront() || !$product->hasData($code)) {
            return '';
        }
        $value = $attribute->getFrontend()->getValue($product);
        return is_scalar($value) || $value instanceof \Stringable ? Text::clean((string) $value) : '';
    }

    public function category(Product $product, Store $store): ?Category
    {
        $collection = $product->getCategoryCollection()->setStoreId((int) $store->getId())
            ->addAttributeToSelect('name')->addIsActiveFilter()
            ->addFieldToFilter('path', ['like' => '1/' . $store->getRootCategoryId() . '/%'])
            ->setOrder('level', 'DESC')->setOrder('entity_id', 'ASC')->setPageSize(1);
        $first = $collection->getFirstItem();
        return $first->getId() ? $first : null;
    }
}
