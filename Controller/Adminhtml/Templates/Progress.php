<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Templates;

use KramKit\SeoSuite\Model\Bulk\RepairQueue;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;

class Progress extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = Index::ADMIN_RESOURCE;

    public function __construct(
        Context $context,
        private readonly RepairQueue $queue,
        private readonly JsonFactory $json
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->json->create();
        $result->setHeader('Cache-Control', 'private, no-store', true);
        $key = $this->getRequest()->getParam('plan');
        try {
            $progress = is_string($key) ? $this->queue->progress($key) : null;
        } catch (LocalizedException) {
            $progress = null;
        }
        if (!$progress) {
            $result->setHttpResponseCode(404);
        }
        return $result->setData($progress ?? []);
    }
}
