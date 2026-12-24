<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Magento\Framework\Data\OptionSourceInterface;

class Exclusions extends AbstractSource implements OptionSourceInterface
{
    public function getAllOptions(): array
    {
        return [
            ['value' => 'html', 'label' => __('HTML Sitemap')],
            ['value' => 'xml', 'label' => __('XML Sitemap')],
            ['value' => 'llms', 'label' => __('AI files')],
            ['value' => 'links', 'label' => __('Automatic Cross-links')]
        ];
    }

    public function toOptionArray(): array
    {
        return $this->getAllOptions();
    }
}
