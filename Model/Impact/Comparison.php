<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Impact;

final class Comparison
{
    /** Report only the fields the preview can resolve for the selected page. */
    public static function row(int $id, string $path, array $before, array $after, array $trace): array
    {
        $claims = array_intersect_key($trace['claims'], $after);
        $blocked = array_intersect_key($trace['blocked'], $claims);
        $changes = [];
        $warnings = [];
        foreach ($after as $key => $value) {
            if ($before[$key] !== $value) {
                $changes[] = $key;
            }
        }
        if (array_filter($claims, static fn (array $rules) => count($rules) > 1)) {
            $warnings[] = 'overlap';
        }
        if ($blocked) {
            $warnings[] = 'blocked';
        }
        if (str_starts_with($after['robots'], 'NOINDEX') && !str_starts_with($before['robots'], 'NOINDEX')) {
            $warnings[] = 'noindex';
        }
        if ($before['canonical'] !== $after['canonical']) {
            $warnings[] = 'canonical';
        }
        return compact('id', 'path', 'before', 'after', 'claims', 'blocked', 'changes', 'warnings');
    }

    public const FIELDS = ['title' => 'duplicate', 'description' => 'duplicate_description', 'h1' => 'duplicate_h1'];

    public static function digest(int $scanId, string $field, string $text): ?string
    {
        $text = trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', mb_scrub($text, 'UTF-8')));
        if ($text === '') {
            return null;
        }
        $text = mb_convert_case($text, MB_CASE_FOLD, 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }
        return hash('sha256', $scanId . "\0" . $field . "\0" . $text);
    }

    public static function annotate(array $row, array $matches, string $type): array
    {
        $row['matches'] = $matches;
        foreach (self::FIELDS as $field => $flag) {
            if (isset($matches[$field])) {
                $row['warnings'][] = $flag;
            }
        }
        if (isset($matches['title'])) {
            $row['duplicates'] = array_column(array_filter(
                $matches['title']['peers'],
                static fn (array $peer) => $peer['type'] === $type
            ), 'id');
        }
        foreach (['before', 'after'] as $side) {
            foreach ($row[$side] as $key => $value) {
                if (mb_strlen($value) > 2048) {
                    $row[$side][$key] = mb_substr($value, 0, 2047) . '…';
                }
            }
        }
        return $row;
    }
}
