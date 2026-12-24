<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use KramKit\SeoSuite\Model\Config;

final class AdditionalMetadata
{
    public const PRIORITY_PATH = 'sitemap/extra_priority';
    public const FREQUENCY_PATH = 'sitemap/extra_changefreq';

    private const FREQUENCIES = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];

    public function __construct(private readonly Config $config)
    {
    }

    /** @return array{priority: string, changeFrequency: string} */
    public function forStore(int $storeId): array
    {
        $priority = trim($this->config->value(self::PRIORITY_PATH, $storeId));
        $frequency = trim($this->config->value(self::FREQUENCY_PATH, $storeId));

        return [
            'priority' => self::validPriority($priority) ? number_format((float) $priority, 1, '.', '') : '0.5',
            'changeFrequency' => self::validFrequency($frequency) ? $frequency : 'weekly',
        ];
    }

    public static function validPriority(string $value): bool
    {
        return preg_match('/^(?:0(?:\.[0-9]+)?|1(?:\.0+)?|\.[0-9]+)$/D', $value) === 1;
    }

    public static function validFrequency(string $value): bool
    {
        return in_array($value, self::FREQUENCIES, true);
    }
}
