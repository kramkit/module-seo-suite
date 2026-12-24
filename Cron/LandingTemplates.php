<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Cron;

use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Landing\Publisher;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;
use Throwable;

class LandingTemplates
{
    public function __construct(
        private readonly Scope $scope,
        private readonly Config $config,
        private readonly Publisher $publisher,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        foreach ($this->scope->active() as $store) {
            $storeId = (int) $store->getId();
            if (!$store instanceof Store || !$this->config->enabled($storeId)
                || !$this->config->flag('landing_profiles/enabled', $storeId)
                || !$this->config->flag('landing_profiles/scheduled', $storeId)
            ) {
                continue;
            }
            try {
                $this->publisher->run($store, apply: true);
            } catch (Throwable $error) {
                $this->logger->error('Scheduled landing profile update failed.', ['store_id' => $storeId, 'exception' => $error]);
            }
        }
    }
}
