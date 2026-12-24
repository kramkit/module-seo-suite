<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Audit;

use KramKit\SeoSuite\Model\Audit\Csv;
use KramKit\SeoSuite\Model\Audit\CsvDownload;
use KramKit\SeoSuite\Model\Audit\Report;
use KramKit\SeoSuite\Model\Audit\Scope;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Throwable;

class Export extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = Index::ADMIN_RESOURCE;

    public function __construct(
        Context $context,
        private readonly Scope $scope,
        private readonly Report $report,
        private readonly Csv $csv,
        private readonly CsvDownload $download,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface|ResponseInterface
    {
        $params = $this->report->filters($this->getRequest()->getParams());
        try {
            $selector = $this->getRequest()->getParam('store');
            $store = is_string($selector) ? $this->scope->findGridStore($selector) : null;
            if ($store === null) {
                throw new LocalizedException(__('Select an active storefront store view.'));
            }
            $params['store'] = (int) $store->getId();
            return $this->download->create('seo-metadata-' . $store->getId() . '.csv', function ($stream) use (
                $store,
                $params
            ): void {
                foreach ($this->csv->lines($store, $params) as $line) {
                    $stream->writeCsv($line);
                }
            });
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (Throwable $exception) {
            $this->logger->error('Could not export the SEO metadata report.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Could not create the SEO report export.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index', $params);
    }
}
