<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use Magento\Framework\Exception\LocalizedException;

class Placement
{
    public const APPLY_FIELD = 'kramkit_faq_apply';
    public const GROUPS_FIELD = 'kramkit_faq_groups';

    public function __construct(private readonly Storage $storage)
    {
    }

    public function options(int $store): array
    {
        $db = $this->storage->db();
        $groups = $db->select()->from($this->storage->table(Storage::GROUP), ['value' => 'group_id', 'title', 'store_id'])
            ->order(['sort_order ASC', 'group_id ASC']);
        if ($store > 0) {
            $groups->where('store_id IN (?)', [0, $store]);
        }

        return array_map(static fn (array $group): array => [
            'value' => (string) $group['value'],
            'label' => sprintf('#%d %s', $group['value'], $group['title']),
        ], $db->fetchAll($groups));
    }

    /** @return list<string> */
    public function assignments(string $type, int $id, int $store): array
    {
        if ($id < 1 || !in_array($type, Fields::TYPES, true)) {
            return [];
        }

        $db = $this->storage->db();
        return array_map('strval', $db->fetchCol(
            $db->select()->from($this->storage->table(Storage::TARGET), ['group_id'])
                ->where('target_type = ?', $type)->where('target_value = ?', (string) $id)
                ->where('store_id = ?', $store)->order('group_id ASC')
        ));
    }

    /** @return list<int> */
    public static function groupIds(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_string($value)) {
            $value = array_map('trim', explode(',', $value));
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw new LocalizedException(__('Select valid FAQ blocks.'));
        }

        return array_values(array_unique(array_map(static fn (mixed $id): int => Fields::id($id), $value)));
    }

    /**
     * Replace links inside the native entity save transaction.
     *
     * @param list<int> $groups
     */
    public function replace(string $type, int $id, int $store, array $groups): void
    {
        if ($id < 1 || $store < 0 || !in_array($type, Fields::TYPES, true)) {
            throw new LocalizedException(__('Invalid FAQ page assignment.'));
        }
        $db = $this->storage->db();
        if ($groups !== []) {
            $eligible = $db->select()->from($this->storage->table(Storage::GROUP), ['group_id'])
                ->where('group_id IN (?)', $groups);
            if ($store > 0) {
                $eligible->where('store_id IN (?)', [0, $store]);
            }
            if (count($db->fetchCol($eligible)) !== count($groups)) {
                throw new LocalizedException(__('A selected FAQ block is unavailable for this store view.'));
            }
        }
        $table = $this->storage->table(Storage::TARGET);
        $db->delete($table, [
            'store_id = ?' => $store, 'target_type = ?' => $type, 'target_value = ?' => (string) $id,
        ]);
        if ($groups !== []) {
            $db->insertMultiple($table, array_map(static fn (int $group): array => [
                'group_id' => $group, 'store_id' => $store, 'target_type' => $type, 'target_value' => (string) $id,
            ], $groups));
        }
    }
}
