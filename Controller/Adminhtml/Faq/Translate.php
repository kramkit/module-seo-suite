<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Faq;

use KramKit\SeoSuite\Model\Faq\Fields;
use KramKit\SeoSuite\Model\Faq\FormData;
use KramKit\SeoSuite\Model\Faq\Management;
use KramKit\SeoSuite\Model\Faq\Translation;
use Magento\Backend\App\Action;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class Translate extends WriteAction
{
    public const DRAFT_KEY = 'kramkit_seo_faq_translation';

    public function __construct(
        Action\Context $context,
        Management $management,
        LoggerInterface $logger,
        private readonly Translation $translation,
        private readonly StoreManagerInterface $stores,
        private readonly DataPersistorInterface $drafts
    ) {
        parent::__construct($context, $management, $logger);
    }

    public function execute(): ResultInterface
    {
        $kind = Management::kind($this->getRequest()->getParam('kind'));
        $id = 0;
        try {
            $this->validateFormKey();
            $id = Fields::id($this->getRequest()->getParam('id'));
            $store = $this->stores->getStore(Fields::id($this->getRequest()->getParam('translate_store')));
            if (!$store instanceof Store) {
                throw new LocalizedException(__('Select an active storefront store view.'));
            }

            $this->drafts->set(self::DRAFT_KEY, $this->translation->draft($store, $kind, $id));
            $this->messageManager->addNoticeMessage(__('Review the FAQ translation draft in the form and save to keep it.'));
        } catch (LocalizedException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        } catch (Throwable $error) {
            $this->logger->error('Could not generate FAQ translation draft.', ['exception' => $error]);
            $this->messageManager->addErrorMessage(__('Could not generate the FAQ translation draft.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/edit', [
            'kind' => $kind, 'id' => $id, 'store' => FormData::scope($this->getRequest()->getParam('store')),
        ]);
    }
}
