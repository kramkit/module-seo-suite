<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Observer;

use KramKit\SeoSuite\Model\Llms\PublicationStorage;
use KramKit\SeoSuite\Model\Llms\Settings;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

final class PublicationChanged implements ObserverInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly StoreManagerInterface $stores,
        private readonly PublicationStorage $storage,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        // Shared CMS assignments and category moves can affect stores beyond the save scope.
        foreach ($this->stores->getStores() as $store) {
            $id = (int) $store->getId();
            try {
                if ($this->settings->enabled($id) && $this->settings->flag('on_change', $id)) {
                    $this->storage->mark($id);
                }
            } catch (\Throwable $error) {
                $this->logger->warning('Could not schedule LLMS refresh.', ['store_id' => $id, 'exception' => $error]);
            }
        }
    }
}
