<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Cron;

use KramKit\SeoSuite\Model\Sitemap\Publication;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class RichSitemapRefresh
{
    public function __construct(
        private readonly Publication $publication,
        private readonly StoreManagerInterface $stores,
        private readonly State $state,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        $this->state->emulateAreaCode(Area::AREA_FRONTEND, function (): void {
            foreach ($this->stores->getStores() as $store) {
                try {
                    $this->publication->publish($store);
                } catch (\Throwable $error) {
                    $this->logger->error('Rich sitemap publication failed for a store view.', [
                        'store_id' => $store->getId(),
                        'exception' => $error,
                    ]);
                }
            }
        });
    }
}
