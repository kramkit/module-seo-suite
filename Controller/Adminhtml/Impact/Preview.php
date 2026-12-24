<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Impact;

use KramKit\SeoSuite\Model\Audit\Csv;
use KramKit\SeoSuite\Model\Audit\CsvDownload;
use KramKit\SeoSuite\Model\Impact\Comparison;
use KramKit\SeoSuite\Model\Impact\Preview as Report;
use KramKit\SeoSuite\Model\Impact\ScanExpired;
use KramKit\SeoSuite\Model\Impact\Scanner;
use KramKit\SeoSuite\Model\Impact\ScanStorage;
use Magento\Backend\App\Action;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Preview extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_SeoSuite::config';

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $json,
        private readonly Report $comparison,
        private readonly LoggerInterface $logger,
        private readonly Session $session,
        private readonly Scanner $scanner,
        private readonly ScanStorage $storage,
        private readonly CsvDownload $download
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('KramKit_SeoSuite::audit');
    }

    public function execute(): Json|ResponseInterface
    {
        $result = $this->json->create();
        $result->setHeader('Cache-Control', 'private, no-store', true);
        try {
            $owner = (int) $this->session->getUser()?->getId();
            if (!$owner || !$this->_formKeyValidator->validate($this->getRequest())) {
                throw new LocalizedException(__('Your form session has expired. Refresh the page and try again.'));
            }
            $data = $this->dispatchScan($owner);
            return is_array($data) ? $result->setData(['success' => true] + $data) : $data;
        } catch (ScanExpired $error) {
            return $result->setData(['success' => false, 'expired' => true, 'message' => $error->getMessage()]);
        } catch (LocalizedException $error) {
            $message = $error->getMessage();
        } catch (\Throwable $error) {
            $this->logger->error('SEO rule preview failed.', ['exception' => $error]);
            $message = (string) __('Could not compare rules. Check the store configuration and try again.');
        }
        return $result->setData(['success' => false, 'message' => $message]);
    }

    private function dispatchScan(int $owner): array|ResponseInterface
    {
        $request = $this->getRequest();
        $store = filter_var($request->getPost('store'), FILTER_VALIDATE_INT);
        $phase = $request->getPost('phase', '');
        $token = $request->getPost('token', '');
        $draft = $request->getPost('rules');
        $invalid = new LocalizedException(__('Check the store view, page type and rule list.'));
        if (!$store || $store < 1 || !is_string($token) || !is_string($phase)) {
            throw $invalid;
        }
        if ($phase === 'cancel') {
            $this->storage->cancel($owner, $store, $token);
            return [];
        }
        if (!is_string($draft)) {
            throw $invalid;
        }
        if ($phase === 'start') {
            return $this->scanner->start($owner, $store, $draft);
        }
        if ($phase === 'step') {
            return $this->scanner->step($owner, $store, $draft, $token);
        }
        $scan = $phase === '' ? null : $this->scanner->ready($owner, $store, $draft, $token);
        if ($phase === '' || $phase === 'page') {
            $after = filter_var($request->getPost('after', '0'), FILTER_VALIDATE_INT);
            $type = $request->getPost('type');
            $ids = $request->getPost('ids', '');
            if ($after === false || !is_string($type) || !is_string($ids)) {
                throw $invalid;
            }
            return $this->comparison->run($store, $type, $ids, $draft, $after, Report::SIZE, $scan);
        }
        if ($phase === 'export') {
            $id = (int) $scan['scan_id'];
            return $this->download->create("duplicate-pages-$store.csv", function ($stream) use ($store, $id): void {
                $stream->writeCsv(['store_id', 'type', 'id', 'path', 'field', 'group', 'count', 'excerpt']);
                $expected = array_sum(array_column($this->storage->totals($id), 'pages'));
                $written = 0;
                foreach ($this->storage->duplicates($id) as $entry) {
                    $stream->writeCsv([
                        $store, $entry['type'], $entry['id'], Csv::safeCell($entry['path']), $entry['field'],
                        $entry['group'], $entry['count'], Csv::safeCell($entry['value']),
                    ]);
                    ++$written;
                }
                if (!$written || $expected !== $written) {
                    throw new ScanExpired();
                }
            });
        }
        $field = $request->getPost('field');
        $offset = filter_var($request->getPost('offset', '0'), FILTER_VALIDATE_INT);
        if (!is_string($field) || !isset(Comparison::FIELDS[$field]) || $offset === false || $offset < 0) {
            throw $invalid;
        }
        $id = (int) $scan['scan_id'];
        if ($phase === 'groups') {
            return $this->storage->groups($id, $field, $offset);
        }
        $group = $request->getPost('group');
        if ($phase === 'members' && is_string($group) && preg_match('/^[a-f0-9]{64}$/D', $group)) {
            return $this->storage->members($id, $field, $group, $offset);
        }
        throw $invalid;
    }
}
