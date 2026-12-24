<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class HomeOptions implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'native', 'label' => __('Keep native URL')],
            ['value' => 'add', 'label' => __('Always append slash')],
            ['value' => 'remove', 'label' => __('Remove trailing slash')]
        ];
    }
}
