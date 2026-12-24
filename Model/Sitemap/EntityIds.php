<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

final class EntityIds
{
    /** @return list<int> */
    public static function parse(string $value): array
    {
        $ids = [];
        foreach (preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            $id = filter_var($part, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /** @return list<string> */
    public static function invalidValues(string $value): array
    {
        return array_values(array_filter(
            preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY),
            static fn (string $part): bool => self::parse($part) === []
        ));
    }
}
