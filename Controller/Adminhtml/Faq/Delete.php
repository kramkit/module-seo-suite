<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Faq;

use KramKit\SeoSuite\Model\Faq\Fields;
use KramKit\SeoSuite\Model\Faq\FormData;
use KramKit\SeoSuite\Model\Faq\Management;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Throwable;

class Delete extends WriteAction
{
    public function execute(): ResultInterface
    {
        $kind = Management::kind($this->getRequest()->getParam('kind'));
        try {
            $this->validateFormKey();
            if ($this->getRequest()->getParam('confirm_delete') !== '1') {
                throw new LocalizedException(__('Confirm that you want to delete the FAQ record.'));
            }
            $this->management->delete($kind, Fields::id($this->getRequest()->getParam('id')));
            $this->messageManager->addSuccessMessage(__('The FAQ record was deleted.'));
        } catch (LocalizedException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        } catch (Throwable $error) {
            $this->logger->error('Could not delete the FAQ record.', ['exception' => $error]);
            $this->messageManager->addErrorMessage(__('Could not delete the FAQ record.'));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index', [
            'kind' => $kind, 'store' => FormData::scope($this->getRequest()->getParam('store')),
        ]);
    }
}
