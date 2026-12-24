<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Sitemap\Model\ItemProvider\ProductConfigReader;

class BatchProductConfigReader extends ProductConfigReader
{
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        private readonly BatchItems $batch
    ) {
        parent::__construct($scopeConfig);
    }

    public function getPriority($storeId): string
    {
        return $this->batch->additionalMetadata((int) $storeId)['priority'] ?? parent::getPriority($storeId);
    }

    public function getChangeFrequency($storeId): string
    {
        return $this->batch->additionalMetadata((int) $storeId)['changeFrequency']
            ?? parent::getChangeFrequency($storeId);
    }
}
