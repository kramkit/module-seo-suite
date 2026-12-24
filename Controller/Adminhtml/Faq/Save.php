<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Faq;

use KramKit\SeoSuite\Model\Faq\Fields;
use KramKit\SeoSuite\Model\Faq\FormData;
use KramKit\SeoSuite\Model\Faq\Management;
use Magento\Backend\App\Action;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\ResultInterface;
use Psr\Log\LoggerInterface;
use Magento\Framework\Exception\LocalizedException;
use Throwable;

class Save extends WriteAction
{
    public function __construct(
        Action\Context $context,
        Management $management,
        LoggerInterface $logger,
        private readonly DataPersistorInterface $formData
    ) {
        parent::__construct($context, $management, $logger);
    }

    public function execute(): ResultInterface
    {
        $kind = Management::kind($this->getRequest()->getParam('kind'));
        $id = 0;
        try {
            $this->validateFormKey();
            $id = Fields::id($this->getRequest()->getParam('id'), true);
            $data = $this->getRequest()->getParams();
            FormData::remember($this->formData, $kind, $id, $data);
            $data['translations'] = Fields::fromForm($data['localized'] ?? [], $data['view_count'] ?? null);
            $id = $this->management->save($kind, $id, $data);
            FormData::forget($this->formData);
            $this->messageManager->addSuccessMessage(__('The FAQ record was saved.'));
        } catch (LocalizedException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        } catch (Throwable $error) {
            $this->logger->error('Could not save the FAQ record.', ['exception' => $error]);
            $this->messageManager->addErrorMessage(__('Could not save the FAQ record.'));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/edit', [
            'kind' => $kind, 'id' => $id, 'store' => FormData::scope($this->getRequest()->getParam('store')),
        ]);
    }
}
