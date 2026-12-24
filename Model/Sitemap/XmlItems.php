<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use KramKit\SeoSuite\Model\Config;
use Magento\Sitemap\Model\ItemProvider\Composite;
use Magento\Sitemap\Model\SitemapItemInterface;
use Magento\Sitemap\Model\SitemapItemInterfaceFactory;

class XmlItems
{
    public function __construct(
        private readonly Config $config,
        private readonly SitemapItemInterfaceFactory $items,
        private readonly XmlEligibility $eligibility,
        private readonly AdditionalMetadata $metadata,
        private readonly AdditionalUrls $additionalUrls
    ) {
    }

    /**
     * @param SitemapItemInterface[] $result
     * @return SitemapItemInterface[]
     */
    public function afterGetItems(Composite $subject, array $result, $storeId): array
    {
        $storeId = (int) $storeId;
        if (!$this->config->enabled($storeId) || !$this->config->flag('sitemap/xml', $storeId)) {
            return $result;
        }

        $excluded = $this->additionalUrls->excluded($storeId);
        $additional = $this->additionalUrls->get($storeId);
        $allowedStandalone = $this->eligibility->standalone(
            array_diff_key($additional + ['' => ''], $excluded),
            $storeId
        );
        $selected = [];
        foreach ($result as $item) {
            $key = Paths::key((string) $item->getUrl());
            if (
                !isset($excluded[$key]) && !isset($selected[$key])
                && ($key !== '' || isset($allowedStandalone['']))
            ) {
                $selected[$key] = $item;
            }
        }
        $extraPaths = array_diff_key(array_intersect_key($additional, $allowedStandalone), $selected);
        if ($extraPaths !== []) {
            $metadata = $this->metadata->forStore($storeId);
            foreach ($extraPaths as $path) {
                $selected[$path] = $this->items->create(['url' => $path] + $metadata);
            }
        }
        return array_values($selected);
    }
}
