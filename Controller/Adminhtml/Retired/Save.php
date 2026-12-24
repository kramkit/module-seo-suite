<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Retired;

use KramKit\SeoSuite\Model\Link\RetiredPaths;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Edit::ADMIN_RESOURCE;

    public function __construct(
        Action\Context $context,
        private readonly RetiredPaths $paths,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $request = $this->getRequest();
        $store = filter_var($request->getPost('store'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $source = $request->getPost('source');
        $result = $this->resultRedirectFactory->create()->setPath('*/*/index', ['store' => $store ?: 0]);
        try {
            if (!$this->_formKeyValidator->validate($request)) {
                throw new LocalizedException(__('Your form session has expired. Refresh the page and try again.'));
            }
            $revision = $request->getPost('revision');
            if (
                !$store || !is_string($source) || !is_string($revision)
                || ($revision !== '' && !preg_match('/^[a-f0-9]{32}$/D', $revision))
            ) {
                throw new LocalizedException(__('Select an existing retired URL.'));
            }

            $row = $this->paths->record($store, $source);
            $result->setPath('*/*/edit', ['store' => $store, '_query' => ['source' => $source]]);
            $operation = $request->getPost('operation');
            if ($operation === 'remove') {
                if ($request->getPost('confirm') !== '1') {
                    throw new LocalizedException(__('Confirm removal of this retired URL.'));
                }
                $this->paths->remove($row, $revision);
                $this->messageManager->addSuccessMessage(__('The retired URL was removed.'));
                return $result->setPath('*/*/index', ['store' => $store]);
            }
            $category = $request->getPost('category');
            $category = filter_var($category === '' ? '0' : $category, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => 4294967295],
            ]);
            $enabled = $request->getPost('enabled');
            if ($operation !== 'save' || !in_array($enabled, ['0', '1'], true) || $category === false) {
                throw new LocalizedException(__('Check the redirect status and destination category ID.'));
            }
            $this->paths->change($row, $revision, $enabled === '1', $category);
            $this->messageManager->addSuccessMessage(__('The retired URL was updated.'));
        } catch (LocalizedException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        } catch (\Throwable $error) {
            $this->logger->error('Could not update a retired URL.', ['exception' => $error]);
            $this->messageManager->addErrorMessage(__('Could not update the retired URL.'));
        }

        return $result;
    }
}
