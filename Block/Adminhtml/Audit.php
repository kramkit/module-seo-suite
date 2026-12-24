<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Controller\Adminhtml\Audit\WriteAction;
use KramKit\SeoSuite\Model\Audit\Report;
use KramKit\SeoSuite\Model\Audit\Limits;
use KramKit\SeoSuite\Model\Audit\SavedViews;
use KramKit\SeoSuite\Model\Audit\Scope;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Store\Api\Data\StoreInterface;

class Audit extends Template
{
    public function __construct(
        Context $context,
        private readonly Scope $scope,
        private readonly Report $report,
        private readonly SavedViews $views,
        private readonly AuthorizationInterface $authorization,
        private readonly Limits $limits,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /** @return list<StoreInterface> */
    public function stores(): array
    {
        return $this->scope->active();
    }

    public function store(): ?StoreInterface
    {
        $selector = $this->getRequest()->getParam('store');
        if ($selector === null) {
            return $this->stores()[0] ?? null;
        }

        return is_string($selector) ? $this->scope->findGridStore($selector) : null;
    }

    public function filters(): array
    {
        return $this->report->filters($this->getRequest()->getParams());
    }

    public function savedViews(): array
    {
        return $this->views->all();
    }

    public function grid(StoreInterface $store, array $filters): array
    {
        return $this->report->page($store, $filters);
    }

    public function hasKeywordFindings(?StoreInterface $store): bool
    {
        return $store !== null && $this->report->hasKeywordFindings($store);
    }

    public function previewLimits(int $storeId): array
    {
        return $this->limits->forStore($storeId ?: null);
    }

    public function canRepair(): bool
    {
        return $this->authorization->isAllowed('KramKit_SeoSuite::templates');
    }

    public function canEdit(): bool
    {
        return $this->authorization->isAllowed(WriteAction::ADMIN_RESOURCE);
    }

    public function editUrl(string $type, int $id, int $storeId): string
    {
        $routes = [
            'product' => ['catalog/product/edit', 'Magento_Catalog::products'],
            'category' => ['catalog/category/edit', 'Magento_Catalog::categories'],
            'cms' => ['cms/page/edit', 'Magento_Cms::save'],
        ];
        [$route, $permission] = $routes[$type];
        if (!$this->authorization->isAllowed($permission)) {
            return '';
        }

        $params = $type === 'cms' ? ['page_id' => $id] : ['id' => $id, 'store' => $storeId];
        return $this->getUrl($route, $params);
    }
}
