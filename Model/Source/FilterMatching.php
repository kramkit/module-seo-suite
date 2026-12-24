<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class FilterMatching implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'exact', 'label' => __('Exact combination only')],
            ['value' => 'first', 'label' => __('Fall back to first matching filter')],
            ['value' => 'last', 'label' => __('Fall back to last matching filter')]
        ];
    }
}
