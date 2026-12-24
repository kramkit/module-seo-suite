<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Generator;
use Magento\Store\Api\Data\StoreInterface;

class Report
{
    public const TYPES = ['product', 'category', 'cms'];
    public const ISSUES = ['missing', 'too_short', 'too_long', 'duplicate'];
    public const FIELDS = ['meta_title', 'meta_description', 'name', 'heading', 'request_path', 'meta_keywords'];
    public const PAGE_SIZE = 25;

    public function __construct(
        private readonly Source $source,
        private readonly Inspection $inspection
    ) {
    }

    /** @return array{mode:string,type:string,issue:string,field:string,q:string,p:int} */
    public function filters(array $params): array
    {
        $default = in_array($params['store'] ?? null, ['0', 0], true);
        $type = $default ? 'category' : ($params['type'] ?? '');
        $issue = $params['issue'] ?? '';
        $field = $params['field'] ?? '';
        $search = is_string($params['q'] ?? null) ? trim($params['q']) : '';
        $page = filter_var($params['p'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, self::PAGE_SIZE)],
        ]);
        return [
            'mode' => $default || ($params['mode'] ?? '') === 'editor' ? 'editor' : 'report',
            'type' => in_array($type, self::TYPES, true) ? $type : '',
            'issue' => in_array($issue, self::ISSUES, true) ? $issue : '',
            'field' => in_array($field, self::FIELDS, true) ? $field : '',
            'q' => mb_substr($search, 0, 200, 'UTF-8'),
            'p' => $page === false ? 1 : $page,
        ];
    }

    public function rows(StoreInterface $store, array $filters): Generator
    {
        $search = $filters['q'];
        $editor = $filters['mode'] === 'editor';
        $type = $filters['type'] !== '' ? $filters['type'] : null;
        if ((int) $store->getId() === 0) {
            if (!$editor || $type !== 'category') {
                return;
            }
            $sourceRows = $this->source->readDefaultCategories();
        } else {
            $sourceRows = $this->source->read($store, $editor ? $type : null, [], !$editor);
        }
        // Findings use the complete store scan so a filter cannot hide a matching page from its group.
        $rows = $editor ? $sourceRows : $this->inspection->scan($sourceRows, (int) $store->getId());

        foreach ($rows as $row) {
            if (($type !== null && $row['entity_type'] !== $type) || !$this->matchesSearch($row, $search)) {
                continue;
            }

            if (!$editor) {
                $row['findings'] = array_values(array_filter(
                    $row['findings'],
                    static fn (array $finding): bool =>
                        ($filters['issue'] === '' || $finding['issue'] === $filters['issue'])
                        && ($filters['field'] === '' || $finding['field'] === $filters['field'])
                ));
                if ($row['findings'] === []) {
                    continue;
                }
            }

            yield $row;
        }
    }

    public function hasKeywordFindings(StoreInterface $store): bool
    {
        return $this->inspection->keywordFindings((int) $store->getId());
    }

    /** @return array{rows: list<array>, has_next: bool} */
    public function page(StoreInterface $store, array $filters): array
    {
        $offset = self::PAGE_SIZE * ($filters['p'] - 1);
        $rows = [];
        foreach ($this->rows($store, $filters) as $row) {
            if ($offset > 0) {
                --$offset;
                continue;
            }
            if (count($rows) === self::PAGE_SIZE) {
                return ['rows' => $rows, 'has_next' => true];
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'has_next' => false];
    }

    private function matchesSearch(array $row, string $search): bool
    {
        if ($search === '' || (string) $row['entity_id'] === $search) {
            return true;
        }
        foreach (['name', 'meta_title', 'meta_description', 'meta_keywords', 'request_path', 'heading'] as $field) {
            if (mb_stripos((string) ($row[$field] ?? ''), $search, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        return false;
    }
}
