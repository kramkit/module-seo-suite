<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class ConfigBackend extends Value
{
    public function beforeSave(): static
    {
        $field = basename((string) $this->getPath());
        $value = $this->getValue() ?? '';
        if (!is_scalar($value) || !mb_check_encoding((string) $value, 'UTF-8')) {
            throw new LocalizedException(__('Enter a valid value for FAQ setting %1.', $field));
        }
        $value = trim((string) $value);
        Settings::validate($field, $value);
        $this->setValue($value);
        return parent::beforeSave();
    }
}
