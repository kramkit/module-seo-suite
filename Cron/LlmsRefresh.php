<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Cron;

use KramKit\SeoSuite\Model\Llms\Publisher;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class LlmsRefresh
{
    public function __construct(
        private readonly Publisher $publisher,
        private readonly StoreManagerInterface $stores,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        foreach ($this->stores->getStores() as $store) {
            try {
                $this->publisher->publish($store);
            } catch (\Throwable $error) {
                $this->logger->error('LLMS publication failed for a store view.', [
                    'store_id' => $store->getId(),
                    'exception' => $error,
                ]);
            }
        }
    }
}
