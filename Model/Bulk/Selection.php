<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Magento\Framework\Exception\LocalizedException;

class Selection
{
    /** @return array{type: ?string, ids: list<int>, attribute_set: ?int} */
    public function parse(mixed $type, mixed $ids, mixed $attributeSet): array
    {
        if ($type === '') {
            $type = null;
        }
        if ($type !== null && !in_array($type, Fields::TYPES, true)) {
            throw new LocalizedException(__('Choose product, category, CMS page, or home page.'));
        }
        if (($ids !== null && !is_string($ids)) || ($attributeSet !== null && !is_string($attributeSet))) {
            throw new LocalizedException(__('IDs must be positive integers.'));
        }

        $list = $ids === null || trim($ids) === '' ? [] : array_map($this->positiveInt(...), explode(',', $ids));
        $set = $attributeSet === null || trim($attributeSet) === '' ? null : $this->positiveInt($attributeSet);
        if ($set !== null && $type !== null && $type !== 'product') {
            throw new LocalizedException(__('The attribute set filter is available for products.'));
        }

        return ['type' => $type, 'ids' => array_values(array_unique($list)), 'attribute_set' => $set];
    }

    private function positiveInt(string $value): int
    {
        $id = filter_var(trim($value), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new LocalizedException(__('IDs must be positive integers.'));
        }
        return $id;
    }
}
