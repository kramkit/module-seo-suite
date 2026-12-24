<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use KramKit\SeoSuite\Model\Impact\Comparison;
use RuntimeException;

/** Select keepers before proposing edits, even when the last page is the only protected member. */
final class RepairIndex
{
    public function build(iterable $pages, array $options, array $limits, ?int $legacyLimit = null): array
    {
        $stream = tmpfile();
        if (!$stream) {
            throw new RuntimeException('Unable to open the repair preview stream.');
        }
        try {
            $keepers = $duplicates = $reserved = [];
            $ordinal = 0;
            foreach ($pages as $page) {
                ++$ordinal;
                $keys = [];
                foreach ($options['fields'] as $field) {
                    $key = self::key($field, $page[$options['source']][$field] ?? null);
                    $other = $options['source'] === 'stored' ? 'effective' : 'stored';
                    $alternate = self::key($field, $page[$other][$field] ?? null);
                    if ($alternate !== null && $alternate !== $key) {
                        $reserved[$alternate] = true;
                    }
                    if ($key === null) {
                        continue;
                    }
                    if (isset($keepers[$key])) {
                        $duplicates[$key] = true;
                    }
                    if (!$page['selected'] || $page['shared'] || !empty($page['blocked'][$field])) {
                        $keepers[$key] = 0;
                    } else {
                        $keepers[$key] ??= $ordinal;
                    }
                    $keys[$field] = $key;
                }
                if ($page['selected'] && $keys) {
                    $line = base64_encode(serialize([$ordinal, $page, $keys])) . "\n";
                    if (fwrite($stream, $line) !== strlen($line)) {
                        throw new RuntimeException('Unable to write the repair preview stream.');
                    }
                }
            }

            $rows = [];
            $kept = $skipped = 0;
            $more = false;
            if (!rewind($stream)) {
                throw new RuntimeException('Unable to rewind the repair preview stream.');
            }
            while (($line = fgets($stream)) !== false) {
                [$ordinal, $page, $keys] = unserialize(base64_decode($line), ['allowed_classes' => false]);
                $after = [];
                foreach ($keys as $field => $key) {
                    if (!isset($duplicates[$key])) {
                        continue;
                    }
                    if ($page['shared'] || !empty($page['blocked'][$field])) {
                        ++$skipped;
                        continue;
                    }
                    if ($keepers[$key] === $ordinal) {
                        ++$kept;
                        continue;
                    }
                    $candidate = UniqueText::propose(
                        $page[$options['source']][$field],
                        $page['name'],
                        $page['identifier'],
                        $limits[$field],
                        $options['strategy'],
                        static function (string $text) use ($field, &$keepers, &$reserved): bool {
                            $digest = self::key($field, $text);
                            return $digest !== null && !isset($keepers[$digest]) && !isset($reserved[$digest]);
                        }
                    );
                    if ($candidate === null) {
                        ++$skipped;
                        continue;
                    }
                    $reserved[self::key($field, $candidate)] = true;
                    $after[$field] = $candidate;
                }
                if (!$after) {
                    continue;
                }
                if (count($rows) === $legacyLimit) {
                    $more = true;
                    break;
                }
                $rows[] = [
                    'type' => $page['type'], 'id' => $page['id'], 'path' => $page['path'],
                    'stored' => array_intersect_key($page['stored'], $after),
                    'effective' => array_intersect_key($page['effective'], $after),
                    'after' => $after,
                ];
            }
            if (!$more && !feof($stream)) {
                throw new RuntimeException('Unable to read the repair preview stream.');
            }
            return compact('rows', 'kept', 'skipped', 'more');
        } finally {
            fclose($stream);
        }
    }

    private static function key(string $field, ?string $value): ?string
    {
        $digest = Comparison::digest(0, $field, (string) $value);
        return $digest === null ? null : hex2bin($digest);
    }
}
