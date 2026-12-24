<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use KramKit\SeoSuite\Model\Audit\CacheTags;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class Management
{
    public const PAGE_SIZE = 25;

    public function __construct(
        private readonly Storage $storage,
        private readonly StoreManagerInterface $stores,
        private readonly CacheInterface $cache,
        private readonly ManagerInterface $events,
        private readonly LoggerInterface $logger
    ) {
    }

    public static function kind(mixed $kind): string
    {
        return in_array($kind, ['group', ...Fields::KINDS], true) ? $kind : 'group';
    }

    public function find(string $kind, int $id): array|false
    {
        $db = $this->storage->db();
        [$table, $idColumn] = $this->definition($kind);
        $select = $db->select()->from(['e' => $table])->where("e.$idColumn = ?", $id);
        if ($kind !== 'group') {
            $select->where('e.kind = ?', $kind);
        }
        $record = $db->fetchRow($select);
        if (!$record) {
            return false;
        }

        $record['translations'] = $this->translations($kind, $id);
        if ($kind === 'group') {
            $record['targets'] = $db->fetchAll($db->select()->from($this->storage->table(Storage::TARGET), [
                'target_type', 'target_value',
            ])->where('group_id = ?', $id)->where('store_id = 0')->order(['target_type ASC', 'target_value ASC']));
            $record['items'] = $db->fetchAll($db->select()->from($this->storage->table(Storage::ITEM), [
                'question_id', 'answer_id', 'sort_order', 'is_active',
            ])->where('group_id = ?', $id)->order(['sort_order ASC', 'question_id ASC', 'answer_id ASC']));
        }
        return $record;
    }

    public function listing(string $kind, string $status, ?int $storeId, string $search, int $group, int $page): array
    {
        $db = $this->storage->db();
        [$table, $idColumn] = $this->definition($kind);
        $select = $db->select()->from(['e' => $table]);
        if ($kind === 'group') {
            if (in_array($status, ['active', 'inactive'], true)) {
                $select->where('e.is_active = ?', (int) ($status === 'active'));
            }
        } else {
            $select->where('e.kind = ?', $kind);
            if (in_array($status, Fields::STATUSES, true)) {
                $select->where('e.status = ?', $status);
            }
            if ($group > 0) {
                $member = $db->select()->from(['item' => $this->storage->table(Storage::ITEM)], [])
                    ->where('item.group_id = ?', $group);
                $column = $kind === 'question' ? 'question_id' : 'answer_id';
                $select->exists($member, "item.$column = e.entry_id");
            }
        }
        if ($storeId !== null) {
            $select->where('e.store_id = ?', $storeId);
        }
        if ($search !== '') {
            $field = $kind === 'group' ? 'title' : 'content';
            $textMatch = $db->quoteInto("LOCATE(?, e.$field) > 0", $search);
            $idMatch = $db->quoteInto("CAST(e.$idColumn AS CHAR) = ?", $search);
            $select->where($textMatch . ' OR ' . $idMatch);
        }

        $rows = $db->fetchAll($select->order("e.$idColumn DESC")
            ->limit(self::PAGE_SIZE + 1, (max(1, $page) - 1) * self::PAGE_SIZE));
        return ['rows' => array_slice($rows, 0, self::PAGE_SIZE), 'has_next' => count($rows) > self::PAGE_SIZE];
    }

    public function save(string $kind, int $id, array $input): int
    {
        $store = Fields::id($input['store_id'] ?? null, true);
        $this->stores->getStore($store);
        $db = $this->storage->db();
        [$table, $idColumn] = $this->definition($kind);
        $valueMax = $kind === 'answer' ? 10000 : 255;
        $translations = Fields::translations($this->text($input, 'translations'), $valueMax);
        foreach (array_keys($translations) as $translatedStore) {
            $this->stores->getStore($translatedStore);
        }
        $record = ['store_id' => $store];

        if ($kind === 'group') {
            $record += [
                'title' => Fields::plain($input['content'] ?? null, $valueMax),
                'sort_order' => Fields::position($input['sort_order'] ?? '0'),
                'is_active' => (int) (($input['is_active'] ?? '') === '1'),
                'on_landing' => (int) (($input['on_landing'] ?? '') === '1'),
            ];
            $items = Fields::items($this->text($input, 'items'));
            $targets = Fields::targets($this->text($input, 'targets'));
            $this->verifyItems($items);
            $this->verifyTargets($targets);
        } else {
            $status = $input['status'] ?? 'inactive';
            if (!in_array($status, Fields::STATUSES, true)) {
                throw new LocalizedException(__('Select a valid FAQ status.'));
            }
            $record += ['kind' => $kind, 'status' => $status, 'content' => Fields::plain($input['content'] ?? null, $valueMax)];
        }

        $db->beginTransaction();
        try {
            if ($id > 0) {
                $this->lockRecord($kind, $id);
                $db->update($table, $record, [$idColumn . ' = ?' => $id]);
            } else {
                $db->insert($table, $record);
                $id = (int) $db->lastInsertId($table);
            }
            [$valueTable, $field] = $this->valueDefinition($kind);
            $rows = [];
            foreach ($translations as $storeId => $value) {
                $rows[] = ['store_id' => $storeId, $field => $value];
            }
            $this->replace($valueTable, $idColumn, $id, $rows);
            if ($kind === 'group') {
                $this->replace($this->storage->table(Storage::ITEM), 'group_id', $id, $items);
                $targets = array_map(static fn (array $target): array => ['store_id' => 0] + $target, $targets);
                $this->replace($this->storage->table(Storage::TARGET), 'group_id', $id, $targets, ['store_id = ?' => 0]);
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }

        $this->invalidate();
        return $id;
    }

    public function delete(string $kind, int $id): void
    {
        $db = $this->storage->db();
        [$table, $idColumn] = $this->definition($kind);
        $where = [$idColumn . ' = ?' => $id];
        if ($kind !== 'group') {
            $where['kind = ?'] = $kind;
        }
        if (!$db->delete($table, $where)) {
            throw new LocalizedException(__('This FAQ record no longer exists.'));
        }
        $this->invalidate();
    }

    private function lockRecord(string $kind, int $id): void
    {
        [$table, $idColumn] = $this->definition($kind);
        $db = $this->storage->db();
        $select = $db->select()->from(['e' => $table], [$idColumn])
            ->where("e.$idColumn = ?", $id)->forUpdate();
        if ($kind !== 'group') {
            $select->where('e.kind = ?', $kind);
        }
        if ($db->fetchOne($select) === false) {
            throw new LocalizedException(__('This FAQ record no longer exists.'));
        }
    }

    private function verifyItems(array $items): void
    {
        $db = $this->storage->db();
        foreach (['question', 'answer'] as $kind) {
            $ids = array_values(array_unique(array_column($items, $kind . '_id')));
            if ($ids === []) {
                continue;
            }
            $found = $db->fetchCol($db->select()->from($this->storage->table(Storage::ENTRY), ['entry_id'])
                ->where('kind = ?', $kind)->where('entry_id IN (?)', $ids));
            if (count($found) !== count($ids)) {
                throw new LocalizedException(__('A FAQ block item refers to a missing question or answer.'));
            }
        }
    }

    private function verifyTargets(array $targets): void
    {
        $db = $this->storage->db();
        $sources = [
            'product' => ['catalog_product_entity', 'entity_id'],
            'category' => ['catalog_category_entity', 'entity_id'],
            'cms' => ['cms_page', 'page_id'],
        ];
        foreach ($sources as $type => [$table, $identifier]) {
            $ids = [];
            foreach ($targets as $target) {
                if ($target['target_type'] === $type) {
                    $ids[] = (int) $target['target_value'];
                }
            }
            if ($ids === []) {
                continue;
            }
            $found = $db->fetchCol($db->select()->from($this->storage->table($table), [$identifier])
                ->where($identifier . ' IN (?)', $ids));
            if (count($found) !== count($ids)) {
                throw new LocalizedException(__('A FAQ block assignment refers to a missing page.'));
            }
        }
    }

    private function replace(string $table, string $column, int $id, array $rows, array $scope = []): void
    {
        $db = $this->storage->db();
        $db->delete($table, [$column . ' = ?' => $id] + $scope);
        if ($rows !== []) {
            $db->insertMultiple($table, array_map(static fn (array $row): array => [$column => $id] + $row, $rows));
        }
    }

    private function translations(string $kind, int $id): array
    {
        [$table, $field] = $this->valueDefinition($kind);
        $column = $kind === 'group' ? 'group_id' : 'entry_id';
        $db = $this->storage->db();
        return $db->fetchPairs($db->select()->from($table, ['store_id', $field])->where($column . ' = ?', $id));
    }

    private function definition(string $kind): array
    {
        return $kind === 'group'
            ? [$this->storage->table(Storage::GROUP), 'group_id']
            : [$this->storage->table(Storage::ENTRY), 'entry_id'];
    }

    private function valueDefinition(string $kind): array
    {
        return $kind === 'group'
            ? [$this->storage->table(Storage::GROUP_VALUE), 'title']
            : [$this->storage->table(Storage::ENTRY_VALUE), 'content'];
    }

    private function text(array $input, string $key): string
    {
        $value = $input[$key] ?? '';
        if (!is_string($value)) {
            throw new LocalizedException(__('The FAQ form contains an invalid field.'));
        }
        return $value;
    }

    public function invalidate(): void
    {
        try {
            $this->cache->clean([Storage::CACHE_TAG]);
            $this->events->dispatch('clean_cache_by_tags', ['object' => new CacheTags([Storage::CACHE_TAG])]);
        } catch (Throwable $error) {
            $this->logger->error('FAQ content was saved, but cache invalidation failed.', ['exception' => $error]);
        }
    }
}
