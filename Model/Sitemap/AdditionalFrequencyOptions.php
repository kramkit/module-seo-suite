<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Magento\Sitemap\Model\Config\Source\Frequency;

class AdditionalFrequencyOptions extends Frequency
{
    public function toOptionArray(): array
    {
        return [
            ['value' => '', 'label' => __('Weekly (default)')],
            ...parent::toOptionArray(),
        ];
    }
}
