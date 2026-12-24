<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Magento\Framework\Data\OptionSourceInterface;

class Robots extends AbstractSource implements OptionSourceInterface
{
    public const VALUES = ['INDEX,FOLLOW', 'INDEX,NOFOLLOW', 'NOINDEX,FOLLOW', 'NOINDEX,NOFOLLOW'];

    public function getAllOptions(): array
    {
        $options = [['value' => '', 'label' => __('Use Page Rules')]];
        foreach (self::VALUES as $value) {
            $options[] = ['value' => $value, 'label' => $value];
        }
        return $options;
    }

    public function toOptionArray(): array
    {
        return $this->getAllOptions();
    }
}
