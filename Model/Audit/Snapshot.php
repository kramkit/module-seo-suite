<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Magento\Store\Api\Data\StoreInterface;

/** Counts visible pages and findings for one storefront store view. */
final class Snapshot
{
    public function __construct(
        private readonly Source $source,
        private readonly Inspection $inspection
    ) {
    }

    public function forStore(StoreInterface $store): array
    {
        $result = [
            'count' => 0,
            'affected' => 0,
            'issues' => array_fill_keys(Report::ISSUES, 0),
            'types' => [],
        ];
        foreach (Report::TYPES as $type) {
            $result['types'][$type] = ['checked' => 0, 'affected' => 0];
        }
        foreach ($this->inspection->scan($this->source->read($store), (int) $store->getId()) as $row) {
            $type = $row['entity_type'];
            ++$result['count'];
            ++$result['types'][$type]['checked'];
            if (!$row['findings']) {
                continue;
            }
            ++$result['affected'];
            ++$result['types'][$type]['affected'];
            foreach (array_unique(array_column($row['findings'], 'issue')) as $issue) {
                ++$result['issues'][$issue];
            }
        }
        return $result;
    }
}
