<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class OrderOptions implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'id', 'label' => __('Oldest IDs first')],
            ['value' => 'new', 'label' => __('Newest IDs first')],
            ['value' => 'name', 'label' => __('Name')]
        ];
    }
}
