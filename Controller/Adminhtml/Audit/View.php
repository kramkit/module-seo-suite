<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Audit;

use KramKit\SeoSuite\Model\Audit\SavedViews;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Throwable;

class View extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Index::ADMIN_RESOURCE;

    public function __construct(
        Action\Context $context,
        private readonly SavedViews $views,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $params = [];
        try {
            if (!$this->_formKeyValidator->validate($this->getRequest())) {
                throw new LocalizedException(__('Your form session has expired. Refresh the page and try again.'));
            }
            $operation = $this->getRequest()->getParam('operation');
            if ($operation === 'save') {
                $params = $this->views->save($this->getRequest()->getParam('view_title'), $this->getRequest()->getParams());
                $this->messageManager->addSuccessMessage(__('The grid view was saved.'));
            } elseif ($operation === 'delete') {
                $this->views->delete($this->getRequest()->getParam('view_id'));
                $this->messageManager->addSuccessMessage(__('The saved grid view was deleted.'));
            } else {
                throw new LocalizedException(__('Choose a grid view action.'));
            }
        } catch (LocalizedException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        } catch (Throwable $error) {
            $this->logger->error('Could not update the SEO metadata grid view.', ['exception' => $error]);
            $this->messageManager->addErrorMessage(__('Could not update the saved grid view.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index', $params);
    }
}
