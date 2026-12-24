<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Magento\Framework\App\ResourceConnection;
use Magento\InventorySalesApi\Api\AreProductsSalableInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Store\Model\StoreManagerInterface;

class Availability
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly AreProductsSalableInterface $salability,
        private readonly StockResolverInterface $stocks,
        private readonly StoreManagerInterface $stores
    ) {
    }

    /** @param list<int> $ids @return array<int, bool> */
    public function forProducts(array $ids, int $storeId): array
    {
        if ($ids === []) {
            return [];
        }
        $store = $this->stores->getStore($storeId);
        $website = $this->stores->getWebsite($store->getWebsiteId());
        $stockId = (int) $this->stocks->execute(SalesChannelInterface::TYPE_WEBSITE, $website->getCode())->getStockId();
        $connection = $this->resource->getConnection();
        $skuById = $connection->fetchPairs($connection->select()
            ->from($this->resource->getTableName('catalog_product_entity'), ['entity_id', 'sku'])
            ->where('entity_id IN (?)', $ids));
        if ($skuById === []) {
            return [];
        }

        $salable = [];
        foreach ($this->salability->execute(array_values($skuById), $stockId) as $status) {
            $salable[$status->getSku()] = $status->isSalable();
        }
        return array_map(static fn (string $sku): bool => $salable[$sku] ?? false, $skuById);
    }
}
