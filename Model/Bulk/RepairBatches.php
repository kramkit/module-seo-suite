<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Impact\Comparison;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;

/** Keep the global collision index on disk and only one catalog slice in memory. */
final class RepairBatches
{
    private const TYPES = ['product', 'category', 'cms'];
    private const SCAN_SIZE = 120;
    private readonly AdapterInterface $db;
    private readonly string $pages;
    private readonly string $values;

    public function __construct(
        ResourceConnection $resource,
        private readonly RepairPlanner $planner,
        private readonly Config $config
    ) {
        $this->db = $resource->getConnection();
        $this->pages = $resource->getTableName('kramkit_seo_repair_page');
        $this->values = $resource->getTableName('kramkit_seo_repair_value');
    }

    public function signature(array $run): string
    {
        $id = $run['store_id'];
        $settings = [$this->planner->limits($id), $this->config->value('general/rules', $id),
            $this->config->flag('general/overwrite', $id)];
        foreach (['product', 'category', 'cms', 'home'] as $type) {
            foreach (['title', 'description', 'h1'] as $field) {
                $settings[] = $this->config->value($type . '/' . $field, $id);
            }
        }
        $signature = hash('sha256', RepairStore::encode($settings));
        if ($run['context']['signature'] !== '' && $run['context']['signature'] !== $signature) {
            throw self::stale();
        }
        return $signature;
    }

    public function advance(Store $store, array $run): array
    {
        if ($run['status'] === 'planning') {
            return $this->plan($run);
        }
        $context = $run['context'];
        $key = $run['plan_key'];
        $filter = new RepairFilter($context['options']);
        $kind = self::TYPES[$context['section']];
        $checked = $run['checked'];
        $status = $run['status'];
        $groups = $pages = [];
        foreach ($this->planner->pages($store, $filter, $kind, $context['cursor']) as $page) {
            ++$checked;
            $context['cursor'] = $page['id'];
            $context['hash'] = hash('sha256', $context['hash'] . RepairStore::encode($page));
            if ($status === 'scanning') {
                $keys = $this->index($groups, $page, $filter->options, $checked);
                if ($keys && $page['selected']) {
                    ++$context['selected'];
                    $pages[] = ['plan_key' => $key, 'ordinal' => $checked] + self::record([$page, $keys]);
                }
            }
            if ($checked - $run['checked'] === self::SCAN_SIZE) {
                break;
            }
        }
        if ($groups) {
            foreach ($this->lookup($key, array_keys($groups)) as $digest => $old) {
                $groups[$digest]['hits'] += (int) $old['hits'];
                $groups[$digest]['keeper'] = min($groups[$digest]['keeper'], (int) $old['keeper']);
            }
            $this->saveGroups($key, $groups);
        }
        foreach (array_chunk($pages, 30) as $chunk) {
            $this->db->insertMultiple($this->pages, $chunk);
        }
        if ($checked - $run['checked'] < self::SCAN_SIZE) {
            $context['cursor'] = 0;
            ++$context['section'];
        }
        $updates = [];
        if ($context['section'] === count(self::TYPES)) {
            if ($status === 'scanning') {
                $context['catalog'] = $checked;
                $updates['fingerprint'] = $context['hash'];
                $context['total'] = $context['selected'];
                $status = $context['phase'] = 'planning';
            } else {
                if ($context['hash'] !== $run['fingerprint'] || $checked !== $context['catalog']) {
                    throw self::stale();
                }
                $context['total'] = $run['items'];
                $status = $context['phase'] = 'applying';
            }
            $checked = 0;
        }
        return $updates + compact('checked', 'context', 'status');
    }

    private function index(array &$groups, array $page, array $options, int $ordinal): array
    {
        $keys = [];
        foreach ($options['fields'] as $field) {
            foreach (['stored', 'effective'] as $source) {
                $digest = Comparison::digest(0, $field, (string) ($page[$source][$field] ?? ''));
                if ($digest === null) {
                    continue;
                }
                $groups[$digest] ??= ['hits' => 0, 'keeper' => PHP_INT_MAX];
                if ($source === $options['source']) {
                    $keys[$field] = $digest;
                    ++$groups[$digest]['hits'];
                    $protected = !$page['selected'] || $page['shared'] || !empty($page['blocked'][$field]);
                    $groups[$digest]['keeper'] = min($groups[$digest]['keeper'], $protected ? 0 : $ordinal);
                }
            }
        }
        return $keys;
    }

    private function lookup(string $key, array $digests): array
    {
        return $this->db->fetchAssoc($this->db->select()->from($this->values, ['digest', 'hits', 'keeper'])
            ->where('plan_key = ?', $key)->where('digest IN (?)', $digests));
    }

    private function saveGroups(string $key, array $groups): void
    {
        $rows = [];
        foreach ($groups as $digest => $group) {
            $rows[] = ['plan_key' => $key, 'digest' => $digest] + $group;
        }
        if ($rows) {
            $this->db->insertOnDuplicate($this->values, $rows, ['hits', 'keeper']);
        }
    }

    private function plan(array $run): array
    {
        $context = $run['context'];
        $key = $run['plan_key'];
        $items = $run['items'];
        $checked = $run['checked'];
        $status = 'planning';
        $options = $context['options'];
        $limits = $this->planner->limits($run['store_id']);
        $records = $this->db->fetchAll($this->db->select()->from($this->pages, ['ordinal', 'payload', 'checksum'])
            ->where('plan_key = ?', $key)->where('ordinal > ?', $context['cursor'])->order('ordinal ASC')->limit(60));
        $batch = $digests = $reserved = $unused = [];
        foreach ($records as $record) {
            $candidate = RepairStore::decode($record);
            $batch[(int) $record['ordinal']] = $candidate;
            foreach ($candidate[1] as $digest) {
                $digests[$digest] = true;
            }
        }
        $groups = $digests ? $this->lookup($key, array_keys($digests)) : [];
        if (count($groups) !== count($digests) || (!$batch && $checked !== $context['selected'])) {
            throw RepairStore::changed();
        }
        foreach ($batch as $ordinal => [$page, $keys]) {
            ++$checked;
            $context['cursor'] = $ordinal;
            $after = [];
            foreach ($keys as $field => $digest) {
                $group = $groups[$digest];
                if ((int) $group['hits'] < 2) {
                    continue;
                }
                if ($page['shared'] || !empty($page['blocked'][$field])) {
                    ++$context['skipped'];
                    continue;
                }
                if ($ordinal === (int) $group['keeper']) {
                    ++$context['kept'];
                    continue;
                }
                $candidate = UniqueText::propose(
                    $page[$options['source']][$field],
                    $page['name'],
                    $page['identifier'],
                    $limits[$field],
                    $options['strategy'],
                    function (string $text) use ($key, $field, &$reserved): bool {
                        $hash = Comparison::digest(0, $field, $text);
                        return $hash !== null && !isset($reserved[$hash]) && !$this->lookup($key, [$hash]);
                    }
                );
                if ($candidate === null) {
                    ++$context['skipped'];
                    continue;
                }
                $reserved[Comparison::digest(0, $field, $candidate)] = ['hits' => 0, 'keeper' => 0];
                $after[$field] = $candidate;
            }
            if (!$after) {
                $unused[] = $ordinal;
                continue;
            }
            $row = $this->planner->snapshot($run['store_id'], [
                'type' => $page['type'], 'id' => $page['id'], 'path' => $page['path'],
                'stored' => array_intersect_key($page['stored'], $after),
                'effective' => array_intersect_key($page['effective'], $after), 'after' => $after,
            ]);
            $this->db->update(
                $this->pages,
                ['position' => ++$items] + self::record($row),
                ['plan_key = ?' => $key, 'ordinal = ?' => $ordinal]
            );
        }
        if ($unused) {
            $this->db->delete($this->pages, ['plan_key = ?' => $key, 'ordinal IN (?)' => $unused]);
        }
        if ($checked === $context['selected']) {
            // Discard the temporary index in bounded transactions, including for very large catalogs.
            $count = $this->db->query($this->db->quoteInto(
                'DELETE FROM ' . $this->db->quoteIdentifier($this->values) . ' WHERE plan_key = ? LIMIT 5000',
                $key
            ))->rowCount();
            if ($count < 5000) {
                $status = $context['phase'] = 'preview';
            }
        } else {
            $this->saveGroups($key, $reserved);
        }
        return compact('items', 'checked', 'status', 'context');
    }

    private static function record(array $data): array
    {
        $payload = RepairStore::encode($data);
        return ['payload' => $payload, 'checksum' => hash('sha256', $payload)];
    }

    private static function stale(): LocalizedException
    {
        return new LocalizedException(__('The catalog or rules changed. Preview the duplicate fixes again.'));
    }
}
