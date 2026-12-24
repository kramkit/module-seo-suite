<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Model\Llms\Document;
use KramKit\SeoSuite\Model\Llms\Inspection;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Store\Model\StoreManagerInterface;

class Documents extends Template
{
    public function __construct(
        Context $context,
        private readonly StoreManagerInterface $stores,
        private readonly Inspection $inspection,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function stores(): array
    {
        return array_filter($this->stores->getStores(), static fn($store) => $store->getIsActive());
    }

    public function selected(): int
    {
        return (int) $this->getRequest()->getParam('store', array_key_first($this->stores()));
    }

    public function file(): Document
    {
        return Document::tryFrom((string) $this->getRequest()->getParam('file')) ?? Document::Index;
    }

    public function report(): ?array
    {
        $store = $this->stores()[$this->selected()] ?? null;
        return $store ? $this->inspection->report($store, $this->file(), (bool) $this->getRequest()->getParam('preview')) : null;
    }

    public function traffic(array $metrics): array
    {
        $days = [];
        $file = $this->file()->value;
        foreach ($metrics as $date => $files) {
            if (!isset($files[$file])) {
                continue;
            }
            $days[$date] = [200 => 0, 304 => 0];
            foreach ([200, 304] as $status) {
                foreach (['GET', 'HEAD'] as $method) {
                    $counts = $files[$file][$status][$method] ?? [];
                    if (is_array($counts)) {
                        $days[$date][$status] += array_sum(array_map('intval', $counts));
                    }
                }
            }
        }
        return $days;
    }

    public function canPublish(): bool
    {
        return $this->_authorization->isAllowed('KramKit_SeoSuite::llms_publish');
    }
}
