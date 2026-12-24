<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Audit;

use KramKit\SeoSuite\Model\Audit\Editor;
use KramKit\SeoSuite\Model\Audit\PreviewStorage;
use KramKit\SeoSuite\Model\Audit\Scope;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;
use Throwable;

class Preview extends WriteAction
{
    public function __construct(
        Context $context,
        private readonly Scope $scope,
        private readonly Editor $editor,
        private readonly PreviewStorage $storage,
        private readonly PageFactory $pages,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $store = $this->getRequest()->getParam('store');
        $params = ['mode' => 'editor'];
        try {
            $this->validateFormKey();
            $scope = is_string($store) ? $this->scope->findGridStore($store) : null;
            if ($scope === null) {
                throw new LocalizedException(__('Select an active storefront store view.'));
            }
            $params['store'] = (int) $scope->getId();
            $selected = $this->getRequest()->getParam('selected');
            $values = $this->getRequest()->getParam('values');
            if (!is_array($selected) || !is_array($values)) {
                throw new LocalizedException(__('Select the rows to preview.'));
            }

            $changes = $this->editor->preview($scope, $selected, $values);
            $this->storage->store((int) $scope->getId(), $changes);
            $page = $this->pages->create();
            $page->setActiveMenu(Index::ADMIN_RESOURCE);
            $page->getConfig()->getTitle()->prepend(__('Preview SEO Metadata Changes'));
            return $page;
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (Throwable $exception) {
            $this->logger->error('Could not preview SEO metadata edits.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Could not preview the changes.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index', $params);
    }
}
