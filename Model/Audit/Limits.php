<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use KramKit\SeoSuite\Model\Config;

final class Limits
{
    private const DEFAULTS = [
        'meta_title' => [30, 60],
        'meta_description' => [70, 160],
        'name' => [1, 70],
        'heading' => [1, 70],
        'request_path' => [1, 100],
    ];
    private const KEYWORDS = [1, 255];

    public function __construct(private readonly Config $config)
    {
    }

    /** @return array<string, array{int, int}> */
    public function forStore(?int $storeId = null): array
    {
        $limits = self::DEFAULTS;
        if ($storeId === null) {
            return $limits;
        }
        if ($this->keywordFindings($storeId)) {
            $limits['meta_keywords'] = self::KEYWORDS;
        }
        foreach ($limits as $field => $defaults) {
            try {
                $limits[$field] = self::parse($this->config->value('audit/' . $field . '_length', $storeId)) ?? $defaults;
            } catch (\InvalidArgumentException) {
                // Independently fall back for values saved outside the validated admin form.
            }
        }
        return $limits;
    }

    public function keywordFindings(int $storeId): bool
    {
        return $storeId > 0 && $this->config->flag('audit/meta_keywords', $storeId);
    }

    /** @return array{int, int}|null */
    public static function parse(string $value): ?array
    {
        if (trim($value) === '') {
            return null;
        }

        if (preg_match('/\A[ \t]*([0-9]{1,5})[ \t]*[-–][ \t]*([0-9]{1,5})[ \t]*\z/uD', $value, $match) !== 1) {
            throw new \InvalidArgumentException('Invalid audit length range.');
        }
        $minimum = (int) $match[1];
        $maximum = (int) $match[2];
        if ($maximum < 1 || $maximum > 65535 || $minimum > $maximum) {
            throw new \InvalidArgumentException('Invalid audit length range.');
        }
        return [$minimum, $maximum];
    }
}
