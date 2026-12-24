<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class MultipleOptions implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'inherit', 'label' => __('Use filter settings')],
            ['value' => 'self', 'label' => __('Include active filters')],
            ['value' => 'category', 'label' => __('Use category URL')],
            ['value' => 'omit', 'label' => __('Omit canonical')]
        ];
    }
}
