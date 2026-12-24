<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Llms;

use KramKit\SeoSuite\Model\Llms\Publisher;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Store\Model\StoreManagerInterface;

class Publish extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_SeoSuite::llms_publish';

    public function __construct(
        Action\Context $context,
        private readonly StoreManagerInterface $stores,
        private readonly Publisher $publisher
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $id = (int) $this->getRequest()->getPost('store');
        try {
            if ($id > 0 && $this->publisher->publish($this->stores->getStore($id), true)) {
                $this->messageManager->addSuccessMessage(__('LLMS documents published.'));
            } else {
                $this->messageManager->addErrorMessage(__('LLMS publishing is disabled for this store view.'));
            }
        } catch (\Throwable $error) {
            $this->messageManager->addErrorMessage(__('Unable to publish the documents.'));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index', ['store' => $id]);
    }
}
