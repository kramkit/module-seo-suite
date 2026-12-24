<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class SlashOptions implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'native', 'label' => __('Keep native URL')],
            ['value' => 'add', 'label' => __('Always append slash')],
            ['value' => 'remove', 'label' => __('Remove trailing slash')],
            ['value' => 'directory', 'label' => __('Append only to extensionless paths')]
        ];
    }
}
