<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Templates;

use KramKit\SeoSuite\Model\Audit\CsvDownload;
use KramKit\SeoSuite\Model\Bulk\AdminPlans;
use KramKit\SeoSuite\Model\Bulk\PlanCsv;
use KramKit\SeoSuite\Model\Bulk\RepairQueue;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;

class Export extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = Index::ADMIN_RESOURCE;

    public function __construct(
        Context $context,
        private readonly AdminPlans $plans,
        private readonly RepairQueue $queue,
        private readonly PlanCsv $csv,
        private readonly CsvDownload $download
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface|ResponseInterface
    {
        try {
            $key = $this->getRequest()->getParam('plan');
            $plan = (is_string($key) ? $this->queue->export($key) : null) ?? $this->plans->load($key);
            if (isset($plan['repair']) && !$this->_authorization->isAllowed('KramKit_SeoSuite::audit')) {
                throw new LocalizedException(__('The SEO template plan ID is invalid.'));
            }
            return $this->download->create('seo-template-plan-' . $key . '.csv', function ($stream) use ($plan): void {
                foreach ($this->csv->lines($plan) as $line) {
                    $stream->write($line);
                }
            });
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }
    }
}
