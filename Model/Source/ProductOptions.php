<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class ProductOptions implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'root', 'label' => __('Root URL')],
            ['value' => 'shortest', 'label' => __('Shortest path')],
            ['value' => 'longest', 'label' => __('Longest path')],
            ['value' => 'deepest', 'label' => __('Most category levels')],
            ['value' => 'shallowest', 'label' => __('Fewest category levels')]
        ];
    }
}
