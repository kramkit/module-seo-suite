<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Config;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class Publication extends Value
{
    public function beforeSave(): static
    {
        $key = basename((string) $this->getPath());
        $value = trim((string) $this->getValue());
        $limit = match ($key) {
            'interval' => 10080,
            'retention' => 365,
            'summary', 'full_summary' => 10000,
            'limit_categories', 'limit_products', 'limit_pages' => 50000,
            default => null
        };
        if ($value !== '' && (($limit !== null && (!ctype_digit($value) || (int) $value > $limit))
            || ($key === 'attributes' && !preg_match('/^[a-z][a-z0-9_]{0,59}(?:\s*,\s*[a-z][a-z0-9_]{0,59}){0,24}$/D', $value))
            || mb_strlen($value) > 1000)) {
            throw new LocalizedException(__('Invalid SEO setting "%1".', $key));
        }
        $this->setValue($value);
        return parent::beforeSave();
    }
}
