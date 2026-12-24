<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;

/** The run row is the durable cursor. Each write batch advances it in the catalog transaction. */
final class RepairStore
{
    public const ACTIVE = ['scanning', 'planning', 'verifying', 'applying', 'restoring'];
    public const WRITES = ['verifying', 'applying', 'restoring'];
    private readonly AdapterInterface $db;
    private readonly string $runs;
    private readonly string $pages;

    public function __construct(ResourceConnection $resource, private readonly Manifest $manifest)
    {
        $this->db = $resource->getConnection();
        $this->runs = $resource->getTableName('kramkit_seo_repair_run');
        $this->pages = $resource->getTableName('kramkit_seo_repair_page');
    }

    public function create(int $owner, Store $store, array $input): string
    {
        $id = (int) $store->getId();
        if ($owner < 1 || !$id || !$store->isActive()) {
            throw new LocalizedException(__('Select an active storefront store view.'));
        }
        $options = (new RepairFilter($input))->options;
        $key = bin2hex(random_bytes(16));
        $context = [
            'header' => $this->manifest->create($id, (string) $store->getCode(), $store->getBaseUrl(), []),
            'options' => $options, 'phase' => 'scanning', 'error' => '', 'warning' => false,
            'section' => 0, 'cursor' => 0, 'total' => 0, 'catalog' => 0, 'selected' => 0,
            'kept' => 0, 'skipped' => 0, 'hash' => '', 'signature' => '',
        ];
        $this->db->insert($this->runs, [
            'plan_key' => $key, 'user_id' => $owner, 'store_id' => $id,
            'status' => 'scanning', 'items' => 0, 'fingerprint' => '',
            'context' => self::encode($context), 'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        return $key;
    }

    public function get(string $key, bool $lock = false): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $key)) {
            return null;
        }
        $row = $this->db->fetchRow($this->db->select()->from($this->runs)
            ->where('plan_key = ?', $key)->where('context IS NOT NULL')->forUpdate($lock));
        if (!$row) {
            return null;
        }
        $row['context'] = json_decode($row['context'], true, 16, JSON_THROW_ON_ERROR);
        foreach (['user_id', 'store_id', 'revision', 'checked', 'items', 'applied', 'restored'] as $name) {
            $row[$name] = (int) $row[$name];
        }
        return $row;
    }

    public function pending(): array
    {
        return $this->db->fetchCol($this->db->select()->from($this->runs, 'plan_key')
            ->where('status IN (?)', self::ACTIVE)->where('context IS NOT NULL')
            ->order(['updated_at ASC', 'revision ASC', 'plan_key ASC'])->limit(20));
    }

    /** Wait for an in-flight write to commit before pausing at its latest checkpoint. */
    public function command(int $owner, string $key, string $operation, bool $canWrite): void
    {
        $this->db->beginTransaction();
        try {
            $run = $this->get($key, true);
            if (!$run || $owner !== $run['user_id']) {
                throw new LocalizedException(__('The SEO template plan ID is invalid.'));
            }
            $next = self::requested($run, $operation);
            if (!$canWrite && in_array($next['context']['phase'], self::WRITES, true)) {
                throw new LocalizedException(__('You are not permitted to save SEO template changes.'));
            }
            $this->save($run, $next);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public static function requested(array $run, string $operation): array
    {
        $status = $run['status'];
        $context = $run['context'];
        $phase = $context['phase'];
        $stopped = in_array($status, ['paused', 'failed'], true);
        $context['error'] = '';
        $checked = $run['checked'];
        if ($operation === 'pause' && in_array($status, self::ACTIVE, true)) {
            $status = 'paused';
        } elseif ($operation === 'resume' && $stopped && $phase !== 'restoring') {
            $status = $phase;
            if ($phase === 'verifying') {
                $checked = $context['section'] = $context['cursor'] = 0;
                $context['hash'] = '';
            }
        } elseif ($operation === 'apply' && $status === 'preview' && $run['items'] > 0) {
            $status = $context['phase'] = 'verifying';
            $context['total'] = $context['catalog'];
            $checked = $context['section'] = $context['cursor'] = 0;
            $context['hash'] = '';
        } elseif (
            $operation === 'restore' && $run['applied'] > 0 && ($status === 'applied'
            || ($stopped && in_array($phase, ['applying', 'restoring'], true)))
        ) {
            $status = $context['phase'] = 'restoring';
            $checked = $run['restored'];
            $context['total'] = $run['restored'] + $run['applied'];
        } else {
            throw self::changed();
        }
        return compact('status', 'context', 'checked');
    }

    public function save(array $run, array $updates): void
    {
        if (isset($updates['context'])) {
            $updates['context'] = self::encode($updates['context']);
        }
        $updates['updated_at'] = gmdate('Y-m-d H:i:s');
        $updates['revision'] = $run['revision'] + 1;
        if (
            $this->db->update($this->runs, $updates, [
            'plan_key = ?' => $run['plan_key'], 'revision = ?' => $run['revision'], 'status = ?' => $run['status'],
            ]) !== 1
        ) {
            throw self::changed();
        }
    }

    public function rows(string $key, int $offset, int $limit): array
    {
        $records = $this->db->fetchAll($this->db->select()->from($this->pages, ['payload', 'checksum', 'position'])
            ->where('plan_key = ?', $key)->where('position > ?', $offset)
            ->order('position ASC')->limit($limit));
        $rows = [];
        foreach ($records as $record) {
            if ((int) $record['position'] !== ++$offset) {
                throw self::changed();
            }
            $rows[] = self::decode($record);
        }
        return $rows;
    }

    public static function decode(array $record): array
    {
        if (!hash_equals($record['checksum'], hash('sha256', $record['payload']))) {
            throw self::changed();
        }
        return json_decode($record['payload'], true, 16, JSON_THROW_ON_ERROR);
    }

    public static function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function changed(): LocalizedException
    {
        return new LocalizedException(__('This repair plan has changed. Reopen the plan before continuing.'));
    }
}
