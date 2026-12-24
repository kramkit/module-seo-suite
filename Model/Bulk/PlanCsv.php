<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Generator;
use RuntimeException;

class PlanCsv
{
    /** @return Generator<string> */
    public function lines(array $plan): Generator
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new RuntimeException('Could not open the template CSV stream.');
        }
        try {
            yield $this->line($stream, [
                'store_id', 'type', 'entity_id', 'field', 'before', 'after', 'had_store_override', 'shared_cms',
            ]);
            foreach ($plan['rows'] as $row) {
                foreach ($row['after'] as $field => $value) {
                    $previous = $row['before'][$field];
                    yield $this->line($stream, [
                        $plan['store_id'],
                        $row['type'],
                        $row['id'],
                        $field,
                        $this->safeCell((string) $previous['value']),
                        $this->safeCell($value),
                        (int) $previous['local'],
                        (int) $row['shared'],
                    ]);
                }
                foreach ($row['gallery'] ?? [] as $image) {
                    yield $this->line($stream, [
                        $plan['store_id'],
                        $row['type'],
                        $row['id'],
                        Fields::galleryField($image['id'], $image['file']),
                        $this->safeCell((string) $image['before']['value']),
                        $this->safeCell($image['after']),
                        (int) $image['before']['local'],
                        0,
                    ]);
                }
            }
        } finally {
            fclose($stream);
        }
    }

    /** @param resource $stream */
    private function line($stream, array $line): string
    {
        ftruncate($stream, 0);
        rewind($stream);
        if (fputcsv($stream, $line, ',', '"', '') === false) {
            throw new RuntimeException('Could not write a template CSV line.');
        }
        rewind($stream);
        return (string) stream_get_contents($stream);
    }

    private function safeCell(string $value): string
    {
        return preg_match('/^[\s\p{Z}\x00-\x1f\x7f]*[=+@\-＝＋＠－]|^[\r\n\t]/u', $value)
            ? "'" . $value
            : $value;
    }
}
