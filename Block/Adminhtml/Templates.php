<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Controller\Adminhtml\Templates\Update;
use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Bulk\AdminPlans;
use KramKit\SeoSuite\Model\Bulk\RepairHistory;
use KramKit\SeoSuite\Model\Bulk\RepairQueue;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;

class Templates extends Template
{
    public function __construct(
        Context $context,
        private readonly Scope $scope,
        private readonly AdminPlans $plans,
        private readonly AuthorizationInterface $authorization,
        private readonly RepairHistory $history,
        private readonly RepairQueue $queue,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function stores(): array
    {
        return $this->scope->active();
    }

    public function planKey(): string
    {
        $key = $this->getRequest()->getParam('plan');
        return is_string($key) ? $key : '';
    }

    public function plan(): ?array
    {
        $key = $this->planKey();
        if ($key === '') {
            return null;
        }

        try {
            $page = filter_var($this->getRequest()->getParam('p', 1), FILTER_VALIDATE_INT);
            $plan = $this->canAudit() ? $this->queue->view($key, $page && $page > 0 ? $page : 1) : null;
            $plan ??= $this->plans->load($key);
            return isset($plan['repair']) && !$this->canAudit() ? null : $plan;
        } catch (LocalizedException) {
            return null;
        }
    }

    public function canAudit(): bool
    {
        return $this->authorization->isAllowed('KramKit_SeoSuite::audit');
    }

    public function repairState(string $key): string
    {
        return $this->history->state($key);
    }

    public function recentRepairs(): array
    {
        return $this->history->recent();
    }

    public function canWrite(): bool
    {
        return $this->authorization->isAllowed(Update::WRITE_RESOURCE);
    }
}
