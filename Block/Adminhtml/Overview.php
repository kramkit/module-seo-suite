<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Audit\Snapshot;
use KramKit\SeoSuite\Model\Config;
use Magento\Backend\Block\Template;
use Magento\Store\Api\Data\StoreInterface;

class Overview extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Scope $scope,
        private readonly Snapshot $snapshot,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function stores(): array
    {
        return $this->scope->active();
    }

    public function selected(): ?StoreInterface
    {
        $selector = $this->getRequest()->getParam('store');
        if ($selector === null) {
            return $this->stores()[0] ?? null;
        }
        return is_string($selector) ? $this->scope->find($selector) : null;
    }

    public function snapshot(StoreInterface $store): array
    {
        return $this->snapshot->forStore($store) + [
            'enabled' => $this->config->enabled((int) $store->getId()),
            'canEdit' => $this->_authorization->isAllowed('KramKit_SeoSuite::edit')
        ];
    }
}
