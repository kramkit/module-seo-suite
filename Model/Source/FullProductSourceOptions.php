<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class FullProductSourceOptions implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'auto', 'label' => __('Use available text')],
            ['value' => 'meta_description', 'label' => __('Search snippet text')],
            ['value' => 'short_description', 'label' => __('Product summary')],
            ['value' => 'description', 'label' => __('Description')],
            ['value' => 'none', 'label' => __('Do not publish descriptions')]
        ];
    }
}
