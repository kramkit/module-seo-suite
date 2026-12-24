<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Model\Draft\PublicationAccess;
use KramKit\SeoSuite\Model\Draft\Queue;
use Magento\Backend\Block\Template;
use Magento\Store\Model\StoreManagerInterface;

class Drafts extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly StoreManagerInterface $stores,
        private readonly Queue $queue,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function stores(): array
    {
        return array_filter($this->stores->getStores(), static fn($store) => $store->getIsActive());
    }

    public function storeId(): int
    {
        $stores = $this->stores();
        $id = (int) $this->getRequest()->getParam('store');
        return isset($stores[$id]) ? $id : (int) array_key_first($stores);
    }

    public function canPublish(array $row): bool
    {
        return PublicationAccess::allows($this->_authorization, $row);
    }

    public function drafts(): array
    {
        return $this->queue->recent($this->storeId(), $this->page());
    }

    public function page(): int
    {
        return max(1, (int) $this->getRequest()->getParam('p'));
    }
}
