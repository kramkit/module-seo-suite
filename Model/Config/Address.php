<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Config;

use KramKit\SeoSuite\Model\Page\Rules;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class Address extends Value
{
    public function beforeSave(): static
    {
        $field = basename((string) $this->getPath());
        $value = trim((string) $this->getValue());
        $error = new LocalizedException(__('Invalid SEO setting "%1".', $field));
        if ($field === 'domain' && $value !== '' && !Rules::validUrl($value, true, false)) {
            throw $error;
        }
        if ($field === 'cms_paths' || $field === 'language_types') {
            foreach (Rules::decode($value, false) as $key => $list) {
                if (!is_array($list) || !$list || !array_is_list($list)) {
                    throw $error;
                }
                foreach ($list as $item) {
                    if ($field === 'cms_paths') {
                        if (!is_int($key) || $key < 1 || !is_string($item) || $item === '/' || !Rules::validUrl($item, false, true)) {
                            throw $error;
                        }
                    } elseif (!is_string($key) || !in_array($item, ['home', 'cms', 'product', 'category'], true)) {
                        throw $error;
                    }
                }
            }
        }
        if ($field === 'parents' && $value !== '' && array_diff(array_map('trim', explode(',', $value)), ['grouped', 'configurable', 'bundle'])) {
            throw $error;
        }
        if ($field === 'ignore' && $value !== '') {
            foreach (preg_split('/\R/', $value) as $mask) {
                if (trim($mask) !== '' && !str_starts_with(trim($mask), '/')) {
                    throw $error;
                }
            }
        }
        $this->setValue($value);
        return parent::beforeSave();
    }
}
