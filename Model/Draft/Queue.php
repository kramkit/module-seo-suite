<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Draft;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\ScopeInterface;

class Queue
{
    private const TABLE = 'kramkit_seo_draft';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Config $config,
        private readonly Catalog $catalog,
        private readonly ScopeConfigInterface $scope,
        private readonly Prompt $prompt,
        private readonly Client $client,
        private readonly LockManagerInterface $locks,
        private readonly Editorial $editorial
    ) {
    }

    public function submit(int $store, string $type, array $ids, string $field, string $operation): int
    {
        $provider = $this->config->value('draft/provider', $store);
        $model = $this->config->value('draft/model', $store);
        if (!$this->active($store, $provider, $model)) {
            throw new LocalizedException(__('Configure and enable a text provider for this store view first.'));
        }
        $ids = $this->normalizeIds($ids);
        if ($ids === [] || count($ids) > 25 || !in_array($operation, Editorial::OPERATIONS, true)) {
            throw new LocalizedException(__('Choose an operation and up to 25 items.'));
        }
        $this->editorial->settings($this->config, $store, $type, $operation, $field);
        $now = gmdate('Y-m-d H:i:s');
        $rows = [];
        foreach ($ids as $id) {
            $row = [
                'store_id' => $store, 'entity_type' => $type, 'entity_id' => $id, 'field' => $field,
                'provider' => $provider, 'model' => $model, 'operation' => $operation, 'status' => 'pending',
                'created_at' => $now, 'updated_at' => $now, 'next_at' => $now
            ];
            [, , $source] = $this->catalog->load($row);
            if (strlen($source) > 65000) {
                throw new LocalizedException(__('Shorten the source text before generating a draft.'));
            }
            $rows[] = $row + ['source_text' => $source];
        }
        return (int) $this->resource->getConnection()->insertMultiple($this->table(), $rows);
    }

    /** @return list<int> */
    private function normalizeIds(array $ids): array
    {
        $normalized = [];
        foreach ($ids as $id) {
            if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id)) {
                throw new LocalizedException(__('Use positive numeric item IDs.'));
            }
            $number = filter_var(ltrim((string) $id, '0'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 4294967295],
            ]);
            if ($number === false) {
                throw new LocalizedException(__('Use positive numeric item IDs.'));
            }
            $normalized[$number] = $number;
        }
        return array_values($normalized);
    }

    private function enabled(int $store): bool
    {
        return $store > 0 && $this->config->enabled($store) && $this->config->flag('draft/enabled', $store);
    }

    private function active(int $store, string $provider, string $model): bool
    {
        return $this->enabled($store)
            && in_array($provider, ['openai', 'gemini'], true)
            && $provider === $this->config->value('draft/provider', $store)
            && $model === $this->config->value('draft/model', $store)
            && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,95}$/D', $model)
            && trim($this->config->value("draft/{$provider}_key", $store)) !== '';
    }

    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }

    public function recent(int $store, int $page): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->table())->where('store_id = ?', $store)
            ->order('draft_id DESC')->limitPage(max(1, $page), 25));
    }

    public function execute(): void
    {
        $key = 'kramkit_seo_draft_worker';
        if (!$this->locks->lock($key, 0)) {
            return;
        }
        try {
            $db = $this->resource->getConnection();
            $now = gmdate('Y-m-d H:i:s');
            // A lost response may already be billable. Leave interrupted requests for manual review.
            $db->update($this->table(), ['status' => 'failed', 'message' => 'Interrupted'], [
                'status = ?' => 'running', 'updated_at < ?' => gmdate('Y-m-d H:i:s', time() - 1800)
            ]);
            $jobs = $db->fetchAll($db->select()->from($this->table())->where('status = ?', 'pending')
                ->where('next_at <= ?', $now)->order('draft_id ASC')->limit(5));
            foreach ($jobs as $job) {
                $this->process($job);
            }
            $days = max(1, min(365, (int) $this->config->value('draft/retention', 0)));
            $db->delete($this->table(), [
                'status IN (?)' => ['failed', 'rejected', 'published', 'ready'],
                'updated_at < ?' => gmdate('Y-m-d H:i:s', time() - 86400 * $days)
            ]);
        } finally {
            $this->locks->unlock($key);
        }
    }

    private function process(array $job): void
    {
        $store = (int) $job['store_id'];
        $provider = $job['provider'];
        $attempt = (int) $job['attempts'] + 1;
        $id = (int) $job['draft_id'];
        if (!$this->transition($id, 'pending', 'running', ['attempts' => $attempt])) {
            return;
        }
        try {
            if (!$this->active($store, $provider, $job['model'])) {
                $this->transition($id, 'running', 'failed', ['message' => 'Provider configuration changed']);
                return;
            }
            $settings = $this->editorial->settings(
                $this->config,
                $store,
                $job['entity_type'],
                $job['operation'],
                $job['field']
            );
            $prompt = $this->prompt->build(
                $job,
                $this->catalog->facts($job),
                (string) $this->scope->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $store),
                $settings['guidance'],
                $settings['variants'],
                $settings['max_length']
            );
            $temperature = $this->config->value('draft/temperature', $store);
            $answer = $this->client->write(
                $provider,
                $job['model'],
                $this->config->value("draft/{$provider}_key", $store),
                $prompt,
                is_numeric($temperature) ? (float) $temperature : null
            );
            $values = $this->prompt->options(
                $answer,
                $job['field'],
                $settings['variants'],
                $settings['max_length']
            );
            $this->transition($id, 'running', 'ready', [
                'suggestions' => json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'message' => null
            ]);
        } catch (\Throwable $error) {
            $status = (int) $error->getCode();
            $delay = min(300 * (2 ** min($attempt, 5)), max(1, (int) $this->config->value('draft/retry_minutes', $store)) * 60);
            $deadline = strtotime($job['created_at'] . ' UTC')
                + max(1, (int) $this->config->value('draft/quota_hours', $store)) * 3600;
            $retry = ($status !== 429 || time() + $delay <= $deadline) && in_array($status, [429, 502, 503, 504], true)
                && $attempt < min(5, (int) $this->config->value('draft/attempts', $store));
            $this->transition($id, 'running', $retry ? 'pending' : 'failed', [
                'message' => $status >= 400 && $status < 600 ? 'HTTP ' . $status : 'Review source, provider or response',
                'next_at' => gmdate('Y-m-d H:i:s', time() + $delay)
            ]);
        }
    }

    private function transition(int $id, string $before, string $after, array $changes = []): bool
    {
        return (bool) $this->resource->getConnection()->update($this->table(), $changes + [
            'status' => $after, 'updated_at' => gmdate('Y-m-d H:i:s')
        ], ['draft_id = ?' => $id, 'status = ?' => $before]);
    }

    public function review(
        int $store,
        int $id,
        ?int $selection,
        ?AuthorizationInterface $admin = null
    ): void {
        if ($selection !== null && !$this->enabled($store)) {
            throw new LocalizedException(__('Draft publishing is disabled for this store view.'));
        }
        $db = $this->resource->getConnection();
        $db->beginTransaction();
        try {
            $row = $db->fetchRow($db->select()->from($this->table())->where('draft_id = ?', $id)
                ->where('store_id = ?', $store)->forUpdate(true));
            if (!$row || !in_array($row['status'], ['pending', 'ready'], true)) {
                throw new LocalizedException(__('This draft is no longer available.'));
            }
            if ($selection !== null) {
                if ($admin !== null && !PublicationAccess::allows($admin, $row)) {
                    throw new LocalizedException(__('Content, image labels and URLs require the native Magento edit permission.'));
                }
                $options = json_decode((string) $row['suggestions'], true);
                if ($row['status'] !== 'ready' || !isset($options[$selection])) {
                    throw new LocalizedException(__('Select an available text option.'));
                }
                $this->catalog->apply($row, $options[$selection]);
            }
            $this->transition($id, $row['status'], $selection === null ? 'rejected' : 'published', [
                'message' => $selection === null ? null : 'Option ' . ($selection + 1)
            ]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
