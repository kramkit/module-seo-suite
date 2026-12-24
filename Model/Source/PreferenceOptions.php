<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class PreferenceOptions implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'shortest', 'label' => __('Shortest path')],
            ['value' => 'longest', 'label' => __('Longest path')]
        ];
    }
}
