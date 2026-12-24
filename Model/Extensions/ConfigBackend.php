<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Extensions;

use Magento\Framework\App\Config\Value;

class ConfigBackend extends Value
{
    public function beforeSave(): static
    {
        Feed::parse((string) $this->getValue());
        return parent::beforeSave();
    }
}
