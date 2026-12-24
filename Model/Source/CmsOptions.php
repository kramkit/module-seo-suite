<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class CmsOptions implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'auto', 'label' => __('Only redirected CMS pages')],
            ['value' => 'always', 'label' => __('Prefer hierarchy')],
            ['value' => 'off', 'label' => __('Use identifier')]
        ];
    }
}
