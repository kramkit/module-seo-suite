<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class ConfigBackend extends Value
{
    public function beforeSave()
    {
        try {
            Limits::parse((string) $this->getValue());
        } catch (\InvalidArgumentException $exception) {
            throw new LocalizedException(
                __('Enter a range such as 30-60. The maximum must be from 1 to 65535, and the minimum cannot exceed it.'),
                $exception
            );
        }
        return parent::beforeSave();
    }
}
