<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Generator;
use KramKit\SeoSuite\Model\Config;
use Magento\Framework\DataObject;
use Magento\Sitemap\Model\Batch\Sitemap;
use Magento\Sitemap\Model\ItemProvider\ItemProviderInterface;
use Magento\Sitemap\Model\ResourceModel\Catalog\Batch\Product;
use Magento\Sitemap\Model\SitemapItemInterface;

class BatchItems
{
    private ?BatchSelection $selection = null;

    public function __construct(
        private readonly Config $config,
        private readonly XmlEligibility $eligibility,
        private readonly AdditionalMetadata $metadata,
        private readonly AdditionalUrls $additionalUrls
    ) {
    }

    public function aroundGenerateXml(Sitemap $subject, callable $proceed): Sitemap
    {
        $storeId = (int) $subject->getStoreId();
        $previous = $this->selection;
        $this->selection = null;
        try {
            if ($this->config->enabled($storeId) && $this->config->flag('sitemap/xml', $storeId)) {
                $excluded = $this->additionalUrls->excluded($storeId);
                $additional = $this->additionalUrls->get($storeId);
                $allowedStandalone = $this->eligibility->standalone(
                    array_diff_key($additional + ['' => ''], $excluded),
                    $storeId
                );
                if (!isset($allowedStandalone[''])) {
                    $excluded[''] = '';
                }
                $this->selection = new BatchSelection(
                    $storeId,
                    $excluded,
                    array_intersect_key($additional, $allowedStandalone),
                    $this->metadata->forStore($storeId)
                );
            }
            return $proceed();
        } finally {
            $this->selection = $previous;
        }
    }

    /** @param SitemapItemInterface[] $items */
    public function afterGetItems(ItemProviderInterface $subject, array $items, $storeId): array
    {
        $selection = $this->selection;
        if ($selection === null || $selection->storeId !== (int) $storeId) {
            return $items;
        }
        return array_values(array_filter(
            $items,
            static fn (SitemapItemInterface $item): bool => $selection->includes((string) $item->getUrl(), false)
        ));
    }

    public function afterGetCollection(Product $subject, Generator|false $products, $storeId): Generator|false
    {
        $selection = $this->selection;
        if ($selection === null || $selection->storeId !== (int) $storeId) {
            return $products;
        }
        return $this->selectProducts($products, $selection);
    }

    /** @return array{priority: string, changeFrequency: string}|null */
    public function additionalMetadata(int $storeId): ?array
    {
        $selection = $this->selection;
        return $selection?->storeId === $storeId ? $selection->additionalMetadata() : null;
    }

    private function selectProducts(Generator|false $products, BatchSelection $selection): Generator
    {
        foreach ($products ?: [] as $product) {
            if ($selection->includes((string) $product->getUrl(), true)) {
                yield $product;
            }
        }
        foreach ($selection->additional() as $path) {
            yield new DataObject(['url' => $path]);
        }
    }
}
