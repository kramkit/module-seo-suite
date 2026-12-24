<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Observer;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

final class RefreshPages implements ObserverInterface
{
    public function __construct(private readonly TypeListInterface $cache)
    {
    }

    public function execute(Observer $observer): void
    {
        if ($observer->getEvent()->getChangedPaths()) {
            foreach (['block_html', 'full_page'] as $type) {
                $this->cache->cleanType($type);
            }
        }
    }
}
