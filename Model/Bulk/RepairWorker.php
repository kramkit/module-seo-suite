<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

final class RepairWorker
{
    public function __construct(
        private readonly RepairStore $queue,
        private readonly RepairBatches $batches,
        private readonly RepairAccess $access,
        private readonly Job $job,
        private readonly StoreManagerInterface $stores,
        private readonly ResourceConnection $resource,
        private readonly LockManagerInterface $lock,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        $deadline = microtime(true) + 30;
        do {
            $advanced = false;
            foreach ($this->queue->pending() as $key) {
                $advanced = $this->step($key) || $advanced;
                if (microtime(true) >= $deadline) {
                    return;
                }
            }
        } while ($advanced);
    }

    public function step(string $key): bool
    {
        $mutex = 'kk_repair_' . $key;
        if (!$this->lock->lock($mutex, 0)) {
            return false;
        }
        try {
            $run = $this->queue->get($key);
            if (!$run || !in_array($run['status'], RepairStore::ACTIVE, true)) {
                return false;
            }
            $previous = $this->stores->getStore()->getId();
            try {
                $this->access->assertAllowed($run['user_id'], in_array($run['status'], RepairStore::WRITES, true));
                $store = $this->stores->getStore($run['store_id']);
                $this->stores->setCurrentStore($run['store_id']);
                $header = $run['context']['header'];
                if (
                    !$store instanceof Store || !$store->isActive() || $header['store_code'] !== $store->getCode()
                    || $header['base_url'] !== $store->getBaseUrl() || $header['store_id'] !== (int) $store->getId()
                ) {
                    throw new LocalizedException(__('The template plan belongs to a different store view or base URL.'));
                }
                if ($run['status'] !== 'restoring') {
                    $run['context']['signature'] = $this->batches->signature($run);
                }
                if (in_array($run['status'], ['applying', 'restoring'], true)) {
                    $this->write($store, $run);
                } else {
                    $db = $this->resource->getConnection();
                    $db->beginTransaction();
                    try {
                        $this->queue->save($run, $this->batches->advance($store, $run));
                        $db->commit();
                    } catch (Throwable $e) {
                        $db->rollBack();
                        throw $e;
                    }
                }
            } catch (Throwable $e) {
                $this->failed($run, $e);
            } finally {
                $this->stores->setCurrentStore($previous);
            }
            return true;
        } finally {
            $this->lock->unlock($mutex);
        }
    }

    private function write(Store $store, array $run): void
    {
        $context = $run['context'];
        $restore = $run['status'] === 'restoring';
        $applied = $run['applied'];
        $size = min(40, $restore ? $applied : $run['items'] - $applied);
        if ($size < 1) {
            throw RepairStore::changed();
        }
        $plan = $context['header'];
        $plan['repair'] = $context['options'];
        $plan['rows'] = $this->queue->rows($run['plan_key'], $restore ? $applied - $size : $applied, $size);
        if (count($plan['rows']) !== $size) {
            throw RepairStore::changed();
        }
        if ($restore) {
            $plan['rows'] = array_reverse($plan['rows']);
        }
        $checked = $run['checked'] + $size;
        $applied += $restore ? -$size : $size;
        $restored = $run['restored'] + ($restore ? $size : 0);
        $status = $run['status'];
        if ($checked === $context['total']) {
            $status = $context['phase'] = $restore ? 'restored' : 'applied';
        }
        $updates = compact('status', 'context', 'applied', 'checked', 'restored');
        $result = $this->job->apply($store, $plan, $restore, function () use ($run, $updates): void {
            if (!$this->resource->getConnection()->getTransactionLevel()) {
                throw new LocalizedException(__('SEO template writes require a shared catalog and CMS database.'));
            }
            $this->queue->save($run, $updates);
        });
        if (!$result['refreshed']) {
            $current = $this->queue->get($run['plan_key']);
            $context = $current['context'];
            $context['warning'] = true;
            $this->queue->save($current, compact('context'));
        }
    }

    private function failed(array $run, Throwable $e): void
    {
        $key = $run['plan_key'];
        $current = $this->queue->get($key);
        if (!$current || $current['revision'] !== $run['revision']) {
            return;
        }
        $this->logger->error('SEO repair batch stopped.', ['plan' => $key, 'exception' => $e]);
        $context = $run['context'];
        $context['error'] = match ($e instanceof LocalizedException ? $e->getRawMessage() : '') {
            '%1 changed on %2 #%3 after preview.' => 'conflict',
            'CMS page #%1 changed role or store assignments after preview.' => 'cms',
            'The %1 #%2 is no longer eligible for this store view.' => 'missing',
            'You are not permitted to save SEO template changes.' => 'denied',
            'Saved template updates are disabled for this store view.' => 'disabled',
            'The catalog or rules changed. Preview the duplicate fixes again.' => 'stale',
            'The template plan belongs to a different store view or base URL.' => 'scope',
            'Another template update is running for this store view.' => 'busy',
            default => 'failed',
        };
        if (in_array($context['error'], ['conflict', 'cms', 'missing'], true)) {
            $context['arguments'] = $e->getParameters();
        }
        $this->queue->save($run, ['status' => 'failed', 'context' => $context]);
    }
}
