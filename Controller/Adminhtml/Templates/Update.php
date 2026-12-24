<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Templates;

use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Bulk\AdminPlans;
use KramKit\SeoSuite\Model\Bulk\Job;
use KramKit\SeoSuite\Model\Bulk\RepairHistory;
use KramKit\SeoSuite\Model\Bulk\RepairPlanner;
use KramKit\SeoSuite\Model\Bulk\Selection;
use KramKit\SeoSuite\Model\Bulk\RepairQueue;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;
use Throwable;

class Update extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Index::ADMIN_RESOURCE;
    public const WRITE_RESOURCE = 'KramKit_SeoSuite::edit';

    public function __construct(
        Context $context,
        private readonly Scope $scope,
        private readonly Job $job,
        private readonly AdminPlans $plans,
        private readonly RepairQueue $queue,
        private readonly Selection $selection,
        private readonly RepairPlanner $repairs,
        private readonly RepairHistory $history,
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
            if ($operation === 'repair') {
                $this->requireAudit();
                $store = $this->store($this->getRequest()->getPost('store'));
                $params = ['repair' => 1, 'store' => (int) $store->getId()];
                $params['plan'] = $this->queue->create($store, $this->getRequest()->getPostValue());
            } elseif ($operation === 'preview') {
                $params['plan'] = $this->preview();
            } elseif (in_array($operation, ['apply', 'restore', 'pause', 'resume'], true)) {
                $key = $this->getRequest()->getParam('plan');
                if (!is_string($key)) {
                    throw new LocalizedException(__('The SEO template plan ID is invalid.'));
                }
                $params['plan'] = $key;
                if (!$this->queue->command($key, $operation)) {
                    if (!in_array($operation, ['apply', 'restore'], true)) {
                        throw new LocalizedException(__('Choose a template operation.'));
                    }
                    $this->apply($key, $this->plans->load($key), $operation === 'restore');
                }
            } else {
                throw new LocalizedException(__('Choose a template operation.'));
            }
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (Throwable $exception) {
            $this->logger->error('Could not complete the SEO template plan operation.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Could not complete the template plan operation.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index', $params);
    }

    private function preview(): string
    {
        $request = $this->getRequest();
        $selector = $request->getParam('store');
        $store = $this->store($selector);
        $filters = $this->selection->parse(
            $request->getParam('type'),
            $request->getParam('ids'),
            $request->getParam('attribute_set')
        );
        $fields = ['title', 'description', 'keywords', 'h1'];
        if ($this->_authorization->isAllowed(self::WRITE_RESOURCE)) {
            if ($request->getParam('include_content') === '1') {
                array_push($fields, 'body', 'short', 'alt');
            }
            if ($request->getParam('include_urls') === '1') {
                $fields[] = 'url_key';
            }
        }
        $result = $this->job->preview(
            $store,
            $filters['type'],
            $filters['ids'],
            $filters['attribute_set'],
            $request->getParam('fill_only') === '1',
            allowSharedCms: $request->getParam('allow_shared_cms') === '1',
            allowedFields: $fields
        );
        $this->authorizeNativeEdits($result['plan']);
        $key = $this->plans->save($result['plan']);
        if ($result['more']) {
            $this->messageManager->addNoticeMessage(__('The plan contains the first 1000 changes. Filter to review more entities.'));
        }
        return $key;
    }

    private function requireAudit(): void
    {
        if (!$this->_authorization->isAllowed('KramKit_SeoSuite::audit')) {
            throw new LocalizedException(__('You are not permitted to save SEO template changes.'));
        }
    }

    private function apply(string $key, array $plan, bool $restore): void
    {
        if (!$this->_authorization->isAllowed(self::WRITE_RESOURCE)) {
            throw new LocalizedException(__('You are not permitted to save SEO template changes.'));
        }
        $this->authorizeNativeEdits($plan);
        $store = $this->store((string) $plan['store_id']);
        $review = null;
        if (isset($plan['repair'])) {
            $this->requireAudit();
            $review = function () use ($key, $store, $plan, $restore): void {
                $this->history->transition($key, $plan, $restore);
                if (!$restore) {
                    $this->repairs->verify($store, $plan);
                }
            };
        }
        $result = $this->job->apply($store, $plan, $restore, $review);
        $this->messageManager->addSuccessMessage(
            __('Updated %1 item(s). %2 item(s) already matched.', $result['changed'], $result['unchanged'])
        );
        if (!$result['refreshed']) {
            $this->messageManager->addWarningMessage(__('The values were saved, but cache refresh failed.'));
        }
    }

    private function authorizeNativeEdits(array $plan): void
    {
        $resources = [
            'product' => 'Magento_Catalog::products',
            'category' => 'Magento_Catalog::categories',
            'cms' => 'Magento_Cms::save',
            'home' => 'Magento_Cms::save',
        ];
        foreach ($plan['rows'] as $row) {
            if (
                (!empty($row['gallery']) || array_intersect(array_keys($row['after']), ['body', 'short', 'alt', 'url_key']))
                && !$this->_authorization->isAllowed($resources[$row['type']])
            ) {
                throw new LocalizedException(__('Content, image labels and URLs require the native Magento edit permission.'));
            }
        }
    }

    private function store(mixed $selector): Store
    {
        $store = is_string($selector) ? $this->scope->find($selector) : null;
        if (!$store instanceof Store) {
            throw new LocalizedException(__('Select an active storefront store view.'));
        }
        return $store;
    }
}
