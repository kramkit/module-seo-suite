<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class ConfigBackend extends Value
{
    public function beforeSave(): static
    {
        $key = substr((string) $this->getPath(), strlen(Config::PREFIX));
        $value = $this->getValue() ?? '';
        if (!is_scalar($value) || strlen((string) $value) > 65535) {
            throw new LocalizedException(__('Invalid value for %1.', $key));
        }
        $value = trim((string) $value);
        $errors = match ($key) {
            'sitemap/extra', 'sitemap/exclude' => Paths::invalidLines($value),
            'sitemap/html_links' => ManualLinks::invalidLines($value, true),
            'llms/links' => ManualLinks::invalidLines($value, false),
            'sitemap/html_exclude_products', 'sitemap/html_exclude_categories', 'sitemap/html_exclude_pages',
            'sitemap/xml_exclude_products', 'sitemap/xml_exclude_categories', 'sitemap/xml_exclude_pages',
            'llms/exclude_products', 'llms/exclude_categories', 'llms/exclude_pages' => EntityIds::invalidValues($value),
            default => [],
        };
        if ($errors !== []) {
            throw new LocalizedException(__('Invalid entries in %1 (%2).', $key, implode(', ', $errors)));
        }
        $limit = match ($key) {
            'sitemap/html_depth' => 100,
            'sitemap/xml_rich_refresh_hours' => 168,
            'llms/limit' => 1000,
            'llms/refresh_hours' => 168,
            default => null,
        };
        if ($limit !== null && $value !== '' && (!ctype_digit($value) || (int) $value > $limit)) {
            throw new LocalizedException(__('Enter a whole number up to %1 for %2.', $limit, $key));
        }
        if ($key === 'sitemap/html_sort' && !in_array($value, ['id', 'name'], true)) {
            throw new LocalizedException(__('Invalid sitemap sort order.'));
        }
        if ($key === AdditionalMetadata::PRIORITY_PATH && $value !== '' && !AdditionalMetadata::validPriority($value)) {
            throw new LocalizedException(__('Enter a sitemap priority between 0 and 1, or leave it blank.'));
        }
        if ($key === AdditionalMetadata::FREQUENCY_PATH && $value !== '' && !AdditionalMetadata::validFrequency($value)) {
            throw new LocalizedException(__('Choose a supported sitemap change frequency.'));
        }
        $this->setValue($value);
        return parent::beforeSave();
    }
}
