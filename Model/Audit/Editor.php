<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Generator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;

class Editor
{
    public const FIELDS = ['meta_title' => 255, 'meta_description' => 255, 'meta_keywords' => 1000];

    public function __construct(
        private readonly Source $source,
        private readonly WriteMetadata $writer
    ) {
    }

    public function preview(StoreInterface $store, array $selected, array $values): array
    {
        if ($selected === [] || count($selected) > Report::PAGE_SIZE) {
            throw new LocalizedException(__('Select between one and %1 rows.', Report::PAGE_SIZE));
        }

        $targets = [];
        foreach ($selected as $key) {
            if (!is_string($key) || !preg_match('/^(product|category|cms)-([1-9][0-9]*)$/D', $key, $match)) {
                throw new LocalizedException(__('The selected row is invalid.'));
            }
            $id = filter_var($match[2], FILTER_VALIDATE_INT);
            if ($id === false || !is_array($values[$key] ?? null)) {
                throw new LocalizedException(__('The selected row is invalid.'));
            }
            $this->assertType($store, $match[1]);
            $targets[$match[1]][$id] = $values[$key];
        }

        $changes = [];
        foreach (Report::TYPES as $type) {
            if (!isset($targets[$type])) {
                continue;
            }
            $inputs = $targets[$type];
            foreach ($this->rows($store, $type, array_keys($inputs), false) as $row) {
                $id = $row['entity_id'];
                $change = $this->prepareChange($row, $inputs[$id]);
                if ($change !== []) {
                    $changes[] = $change;
                }
                unset($inputs[$id]);
            }
            if ($inputs !== []) {
                throw new LocalizedException(__('A selected item no longer belongs to this store view.'));
            }
        }
        if ($changes === []) {
            throw new LocalizedException(__('Change at least one field in a selected row.'));
        }

        return $changes;
    }

    /** @return array{saved: int, refreshed: bool} */
    public function apply(StoreInterface $store, array $changes): array
    {
        $this->writer->transaction(function () use ($store, $changes): void {
            $byType = [];
            foreach ($changes as $change) {
                $this->assertType($store, $change['entity_type']);
                $byType[$change['entity_type']][$change['entity_id']] = $change;
            }

            foreach (Report::TYPES as $type) {
                if (!isset($byType[$type])) {
                    continue;
                }
                $remaining = $byType[$type];
                foreach ($this->rows($store, $type, array_keys($remaining), true) as $row) {
                    $id = $row['entity_id'];
                    $change = $remaining[$id];
                    $this->assertCurrent($row, $change);
                    $this->writer->write($type, $id, (int) $store->getId(), $change['after']);
                    unset($remaining[$id]);
                }
                if ($remaining !== []) {
                    throw new LocalizedException(__('An item moved or was deleted. Preview the changes again.'));
                }
            }
        });

        return ['saved' => count($changes), 'refreshed' => $this->writer->refresh($changes)];
    }

    private function assertType(StoreInterface $store, string $type): void
    {
        if ((int) $store->getId() === 0 && $type !== 'category') {
            throw new LocalizedException(__('Default scope editing is available only for categories.'));
        }
        if (!in_array($type, Report::TYPES, true)) {
            throw new LocalizedException(__('The selected row is invalid.'));
        }
    }

    /** @param list<int> $ids */
    private function rows(StoreInterface $store, string $type, array $ids, bool $lock): Generator
    {
        if ((int) $store->getId() === 0) {
            return $this->source->readDefaultCategories($ids, $lock);
        }

        return $lock
            ? $this->source->read($store, $type, $ids, false, true)
            : $this->source->read($store, $type, $ids, false);
    }

    private function prepareChange(array $row, array $values): array
    {
        $before = [];
        $after = [];
        foreach (self::FIELDS as $field => $limit) {
            $submitted = $values[$field] ?? null;
            if (!is_string($submitted)) {
                throw new LocalizedException(__('A metadata value is invalid.'));
            }

            $current = $row[$field];
            if (str_replace(["\r\n", "\r"], "\n", $submitted) === str_replace(["\r\n", "\r"], "\n", (string) $current)) {
                continue;
            }
            $value = trim($submitted);
            if (
                !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $limit
                || preg_match('/[\x00-\x1F\x7F]/', $value)
            ) {
                throw new LocalizedException(
                    __('%1 must be one line of valid text with at most %2 characters.', $field, $limit)
                );
            }
            if ($value !== (string) $current) {
                $before[$field] = $current;
                $after[$field] = $value;
            }
        }

        if ($after === []) {
            return [];
        }

        return [
            'entity_type' => $row['entity_type'],
            'entity_id' => $row['entity_id'],
            'name' => $row['name'],
            'shared' => (bool) ($row['shared'] ?? false),
            'cms_assignments' => $row['entity_type'] === 'cms' ? $this->source->cmsStoreIds($row['entity_id']) : [],
            'before' => $before,
            'after' => $after,
        ];
    }

    private function assertCurrent(array $row, array $change): void
    {
        $current = array_intersect_key($row, $change['before']);
        $assignments = $row['entity_type'] === 'cms' ? $this->source->cmsStoreIds($row['entity_id'], true) : [];
        if ($current !== $change['before'] || $assignments !== ($change['cms_assignments'] ?? [])) {
            throw new LocalizedException(__('Metadata or store assignments changed after preview. Preview again.'));
        }
    }
}
