<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

final class Paths
{
    /** @return array<int|string, string> */
    public static function parse(string $value): array
    {
        $paths = [];
        foreach (self::lines($value) as $line) {
            $path = self::normalize($line);
            if ($path !== null) {
                $paths[$path] = $path;
            }
        }
        return $paths;
    }

    /** @return list<int> */
    public static function invalidLines(string $value): array
    {
        $invalid = [];
        foreach (self::lines($value) as $index => $line) {
            if (self::normalize($line) === null) {
                $invalid[] = $index + 1;
            }
        }
        return $invalid;
    }

    public static function key(string $path): string
    {
        return preg_replace_callback(
            '/%[a-f0-9]{2}/i',
            static fn (array $match): string => strtoupper($match[0]),
            ltrim($path, '/')
        );
    }

    /** @return array<int, string> */
    private static function lines(string $value): array
    {
        return array_filter(
            array_map(
                static fn (string $line): string => trim($line, " \t"),
                preg_split('/\r\n|\n|\r/', $value)
            ),
            static fn (string $line): bool => $line !== ''
        );
    }

    private static function normalize(string $path): ?string
    {
        if (
            preg_match("#^[\p{L}\p{M}\p{N}/_~.!\$&'()+,;=@%\\-]+$#uD", $path) !== 1
            || preg_match('/%(?![a-f0-9]{2})|%2f/i', $path)
            || str_contains($path, '//')
        ) {
            return null;
        }

        $decoded = rawurldecode($path);
        if (
            preg_match('~[\x00-\x1F\x7F:\\x5C?#*]|%[a-f0-9]{2}~i', $decoded)
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $decoded)
        ) {
            return null;
        }

        return self::key($path);
    }
}
