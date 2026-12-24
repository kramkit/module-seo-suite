<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Audit;

use KramKit\SeoSuite\Model\Audit\Editor;
use KramKit\SeoSuite\Model\Audit\PreviewStorage;
use KramKit\SeoSuite\Model\Audit\Scope;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Throwable;

class Apply extends WriteAction
{
    public function __construct(
        Context $context,
        private readonly Scope $scope,
        private readonly Editor $editor,
        private readonly PreviewStorage $storage,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $params = ['mode' => 'editor'];
        try {
            $this->validateFormKey();
            $preview = $this->storage->consume(
                $this->getRequest()->getParam('token'),
                $this->getRequest()->getParam('confirm_shared') === '1',
                $this->getRequest()->getParam('confirm_default') === '1'
            );
            $params['store'] = $preview['store'];
            $store = $this->scope->findGridStore((string) $preview['store']);
            if ($store === null) {
                throw new LocalizedException(__('The store view is no longer active.'));
            }
            $result = $this->editor->apply($store, $preview['changes']);
            $this->messageManager->addSuccessMessage(__('Saved metadata for %1 item(s).', $result['saved']));
            if (!$result['refreshed']) {
                $this->messageManager->addWarningMessage(__('The values were saved, but cache or index refresh failed.'));
            }
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (Throwable $exception) {
            $this->logger->error('Could not apply SEO metadata edits.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Could not save the changes.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index', $params);
    }
}
