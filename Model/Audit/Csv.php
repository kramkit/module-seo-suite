<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Generator;
use Magento\Store\Api\Data\StoreInterface;

class Csv
{
    private const COLUMNS = [
        'store_id', 'store_code', 'entity_type', 'entity_id', 'name', 'heading', 'request_path',
        'meta_title', 'meta_description', 'meta_keywords', 'field', 'issue', 'length', 'minimum',
        'maximum', 'first_entity_type', 'first_entity_id', 'duplicate_count',
    ];

    public function __construct(private readonly Report $report)
    {
    }

    public function lines(StoreInterface $store, array $filters): Generator
    {
        yield self::COLUMNS;
        $scope = ['store_id' => $store->getId(), 'store_code' => $store->getCode()];
        foreach ($this->report->rows($store, $filters) as $row) {
            foreach ($row['findings'] ?? [[]] as $finding) {
                $record = $scope + $row + $finding;
                yield array_map(
                    fn (string $field): string => self::safeCell((string) ($record[$field] ?? '')),
                    self::COLUMNS
                );
            }
        }
    }

    public static function safeCell(string $value): string
    {
        return preg_match('/^[\s\p{Z}\x00-\x1f\x7f]*[=+@\-＝＋＠－]|^[\r\n\t]/u', $value)
            ? "'" . $value
            : $value;
    }
}
