<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Impact;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\ResourceConnection;

/** Load a bounded set of complete catalog lists for the rule editor in one query. */
final class OptionLabels
{
    private const LIMIT = 1500;

    public function __construct(private readonly ResourceConnection $resources)
    {
    }

    public function attach(array $profiles, int $storeId): array
    {
        $codes = [];
        foreach ($profiles as $item) {
            if (in_array($item['input'], ['select', 'multiselect'], true)) {
                $codes[] = $item['code'];
            }
        }
        if (!$codes) {
            return $profiles;
        }
        $db = $this->resources->getConnection();
        $values = $this->resources->getTableName('eav_attribute_option_value');
        $select = $db->select()->from(
            ['a' => $this->resources->getTableName('eav_attribute')],
            ['attribute_code']
        )->joinInner(
            ['t' => $this->resources->getTableName('eav_entity_type')],
            't.entity_type_id = a.entity_type_id',
            []
        )->joinInner(
            ['o' => $this->resources->getTableName('eav_attribute_option')],
            'o.attribute_id = a.attribute_id',
            ['option_id']
        )->joinInner(
            ['d' => $values],
            'd.option_id = o.option_id AND d.store_id = 0',
            ['original' => 'value']
        )->joinLeft(
            ['v' => $values],
            $db->quoteInto('v.option_id = o.option_id AND v.store_id = ?', $storeId),
            ['localized' => 'value']
        )->where('t.entity_type_code = ?', Product::ENTITY)
            ->where('a.attribute_code IN (?)', $codes)
            ->order(['a.attribute_id ASC', 'o.sort_order ASC', 'o.option_id ASC'])
            ->limit(self::LIMIT + 1);

        $options = [];
        foreach ($db->fetchAll($select) as $index => $row) {
            $code = $row['attribute_code'];
            if ($index >= self::LIMIT) {
                unset($options[$code]);
                break;
            }
            $options[$code][] = [(string) $row['option_id'], (string) ($row['localized'] ?? $row['original'])];
        }
        foreach ($profiles as $i => $item) {
            if (!empty($options[$item['code']])) {
                $profiles[$i]['choices'] = $options[$item['code']];
            }
        }
        return $profiles;
    }
}
