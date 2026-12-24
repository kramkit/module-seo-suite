<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Feedback;

use KramKit\SeoSuite\Model\Extensions\Feedback;
use KramKit\SeoSuite\Model\Extensions\Notices;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;

class Submit extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Index::ADMIN_RESOURCE;

    public function __construct(
        Action\Context $context,
        private readonly Feedback $feedback,
        private readonly Notices $notices
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        try {
            $request = $this->getRequest();
            if (!$this->_formKeyValidator->validate($request)) {
                throw new LocalizedException(__('Your form session has expired. Refresh the page and try again.'));
            }
            if ($request->getParam('operation') === 'refresh') {
                $this->notices->refresh();
                $this->messageManager->addSuccessMessage(__('Checked approved notices using the current settings.'));
            } elseif ($request->getParam('operation') === 'send') {
                $this->feedback->send($request->getPostValue());
                $this->messageManager->addSuccessMessage(__('Feedback submitted to the store mail transport.'));
            } else {
                throw new LocalizedException(__('Select an extension action.'));
            }
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Throwable) {
            $this->messageManager->addErrorMessage(__('Could not complete the extension action.'));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
