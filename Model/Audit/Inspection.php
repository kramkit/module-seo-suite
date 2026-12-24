<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Generator;
use RuntimeException;

class Inspection
{
    public function __construct(private readonly Limits $limits)
    {
    }

    public function keywordFindings(int $storeId): bool
    {
        return $this->limits->keywordFindings($storeId);
    }

    /** @return Generator<array<string, int|string>> */
    public function inspect(iterable $rows, ?int $storeId = null): Generator
    {
        foreach ($this->scan($rows, $storeId) as $row) {
            foreach ($row['findings'] as $finding) {
                yield ['entity_type' => $row['entity_type'], 'entity_id' => $row['entity_id']] + $finding;
            }
        }
    }

    /** Every duplicate member references the first other member of its group in this scan. */
    public function scan(iterable $rows, ?int $storeId = null): Generator
    {
        $lengths = $this->limits->forStore($storeId);
        $stream = tmpfile();
        if ($stream === false) {
            throw new RuntimeException('Could not open a temporary metadata audit stream.');
        }

        try {
            [$firstRows, $duplicates, $rowCount] = $this->index($rows, $lengths, $stream);
            if (!rewind($stream)) {
                throw new RuntimeException('Could not rewind the temporary metadata audit stream.');
            }

            for ($ordinal = 0; $ordinal < $rowCount; ++$ordinal) {
                $line = fgets($stream);
                if ($line === false) {
                    throw new RuntimeException('Could not read the temporary metadata audit stream.');
                }

                $row = unserialize(base64_decode($line), ['allowed_classes' => false]);
                $findings = [];
                foreach ($lengths as $field => [$minimum, $maximum]) {
                    if (!array_key_exists($field, $row)) {
                        continue;
                    }

                    $value = $this->normalize($row[$field]);
                    $finding = ['field' => $field];
                    if ($value === '') {
                        $findings[] = $finding + ['issue' => 'missing'];
                        continue;
                    }

                    $length = mb_strlen($value, 'UTF-8');
                    if ($length < $minimum || $length > $maximum) {
                        $findings[] = $finding + [
                            'issue' => $length < $minimum ? 'too_short' : 'too_long',
                            'length' => $length,
                            'minimum' => $minimum,
                            'maximum' => $maximum,
                        ];
                    }

                    $first = $firstRows[$field][$this->fingerprint($field, $value)];
                    if (isset($duplicates[$field][$first])) {
                        [$count, $matchType, $matchId] = $duplicates[$field][$first];
                        // The first row links to the second. All later rows link to the first.
                        if ($first === $ordinal) {
                            $duplicates[$field][$first] = [$count, $row['entity_type'], $row['entity_id']];
                        }
                        $findings[] = $finding + [
                            'issue' => 'duplicate',
                            'first_entity_type' => $matchType,
                            'first_entity_id' => $matchId,
                            'duplicate_count' => $count,
                        ];
                    }
                }

                $row['findings'] = $findings;
                yield $row;
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * Index the first ordinal for each nonempty value and keep counts only for repeated values.
     * The spool preserves row types and original bytes while consuming the source exactly once.
     *
     * @param resource $stream
     */
    private function index(iterable $rows, array $lengths, $stream): array
    {
        $firstRows = [];
        $duplicates = [];
        $ordinal = 0;
        foreach ($rows as $row) {
            foreach ($lengths as $field => $_) {
                $value = $this->normalize($row[$field] ?? null);
                if ($value === '') {
                    continue;
                }

                $fingerprint = $this->fingerprint($field, $value);
                $first = $firstRows[$field][$fingerprint] ?? null;
                if ($first === null) {
                    $firstRows[$field][$fingerprint] = $ordinal;
                } elseif (!isset($duplicates[$field][$first])) {
                    $duplicates[$field][$first] = [2, $row['entity_type'], $row['entity_id']];
                } else {
                    ++$duplicates[$field][$first][0];
                }
            }

            $line = base64_encode(serialize($row)) . "\n";
            if (fwrite($stream, $line) !== strlen($line)) {
                throw new RuntimeException('Could not write the temporary metadata audit stream.');
            }
            ++$ordinal;
        }

        return [$firstRows, $duplicates, $ordinal];
    }

    private function normalize(?string $value): string
    {
        $utf8 = mb_scrub($value ?? '', 'UTF-8');
        return trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $utf8), ' ');
    }

    private function fingerprint(string $field, string $value): string
    {
        // URL paths can legitimately differ by case.
        if ($field !== 'request_path') {
            $value = mb_convert_case($value, MB_CASE_FOLD, 'UTF-8');
            if (class_exists(\Normalizer::class)) {
                $value = \Normalizer::normalize($value, \Normalizer::FORM_C) ?: $value;
            }
        }

        return hash('sha256', $value, true);
    }
}
