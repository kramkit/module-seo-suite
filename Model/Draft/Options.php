<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Draft;

final class Options
{
    public static function valid(string $key, string $value): bool
    {
        if ($key === 'cron_schedule') {
            return self::schedule($value);
        }
        if ($key === 'temperature') {
            return $value === '' || (preg_match('/^[0-2](?:\.\d{1,2})?$/D', $value) && (float) $value <= 2);
        }
        $max = match ($key) {
            'variants', 'attempts' => 5,
            'retry_minutes' => 1440,
            'quota_hours' => 168,
            'retention' => 365,
            default => 0
        };
        return ctype_digit($value) && (int) $value >= 1 && (int) $value <= $max;
    }

    private static function schedule(string $pattern): bool
    {
        $parts = preg_split('/\s+/', trim($pattern));
        if (count($parts) !== 5) {
            return false;
        }
        foreach ([[0, 59], [0, 23], [1, 31], [1, 12], [0, 6]] as $key => [$min, $max]) {
            foreach (explode(',', $parts[$key]) as $term) {
                if (!preg_match('~^(\*|\d{1,2})(?:-(\d{1,2}))?(?:/([1-9]\d?))?$~D', $term, $m)) {
                    return false;
                }
                $range = ($m[2] ?? '') !== '';
                if ($m[1] === '*') {
                    if ($range) {
                        return false;
                    }
                } elseif (
                    (int) $m[1] < $min || (int) $m[1] > $max
                    || ($range && ((int) $m[2] < (int) $m[1] || (int) $m[2] > $max))
                ) {
                    return false;
                }
                if (isset($m[3]) && (int) $m[3] > $max + 1 - $min) {
                    return false;
                }
            }
        }
        return true;
    }
}
