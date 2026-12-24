<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Draft;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class ConfigBackend extends Value
{
    public function beforeSave(): static
    {
        $value = $this->getValue() ?? '';
        if (!is_scalar($value)) {
            throw new LocalizedException(__('Enter valid JSON for the editorial settings.'));
        }
        $value = (string) $value;
        $key = basename((string) $this->getPath());
        if ($key === 'editorial') {
            Editorial::parse($value);
        } elseif (!Options::valid($key, trim($value))) {
            throw new LocalizedException(__('Invalid SEO setting "%1".', $key));
        }
        $this->setValue(trim($value));
        return parent::beforeSave();
    }
}
