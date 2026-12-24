<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Magento\Framework\Data\OptionSourceInterface;

class SortOptions implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'id', 'label' => __('Entity ID')],
            ['value' => 'name', 'label' => __('Name')],
        ];
    }
}
