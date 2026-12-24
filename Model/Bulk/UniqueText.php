<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use KramKit\SeoSuite\Model\Page\Text;

/** Builds a readable, length-limited candidate after checking the whole target scope. */
final class UniqueText
{
    public static function propose(
        string $original,
        string $name,
        string $identifier,
        int $limit,
        string $strategy,
        callable $available
    ): ?string {
        if ($limit < 3 || !in_array($strategy, ['name', 'identifier'], true)) {
            return null;
        }
        $original = self::clean($original);
        $name = self::clean($name);
        $identifier = self::clean($identifier);
        if ($original === '' || $identifier === '') {
            return null;
        }

        $useName = $strategy === 'name' && $name !== '' && mb_stripos($original, $name, 0, 'UTF-8') === false;
        for ($number = $useName ? -1 : 0; $number <= 10000; ++$number) {
            $suffix = match ($number) {
                -1 => $name,
                0 => $identifier,
                default => $identifier . ' ' . $number,
            };
            $remaining = $limit - mb_strlen($suffix, 'UTF-8') - 3;
            if ($remaining < 1 && $number >= 0) {
                return null;
            }
            if ($remaining < 1) {
                continue;
            }
            $base = rtrim(mb_substr($original, 0, $remaining, 'UTF-8'));
            if ($base === '') {
                continue;
            }
            $candidate = $base . ' | ' . $suffix;
            if (mb_strtolower($candidate, 'UTF-8') !== mb_strtolower($original, 'UTF-8') && $available($candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    private static function clean(string $value): string
    {
        return Text::clean((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', mb_scrub($value, 'UTF-8')));
    }
}
