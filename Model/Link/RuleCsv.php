<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Link;

use Magento\Framework\Exception\LocalizedException;

final class RuleCsv
{
    public const COLUMNS = [
        'redirects' => ['source', 'target', 'status'],
        'keywords' => ['phrase', 'target'],
        'advanced_redirects' => ['source', 'target', 'status', 'priority', 'from', 'until', 'enabled'],
        'advanced_keywords' => ['phrase', 'target', 'scope', 'priority', 'limit', 'title', 'window', 'rel', 'exclude'],
    ];

    public function __construct(private readonly RuleParser $parser)
    {
    }

    public function validate(string $type, string $value): void
    {
        match ($type) {
            'redirects' => $this->parser->parseRedirects($value),
            'keywords' => $this->parser->parseKeywords($value),
            'advanced_redirects' => $this->parser->parseAdvancedRedirects($value),
            'advanced_keywords' => $this->parser->parseAdvancedKeywords($value),
            default => throw new LocalizedException(__('Unknown link rule type.')),
        };
    }

    /** @param resource $stream */
    public function read(string $type, $stream): string
    {
        $columns = $this->columns($type);
        $header = fgetcsv($stream, 65536, ',', '"', '');
        if (is_array($header) && is_string($header[0]) && str_starts_with($header[0], "\xEF\xBB\xBF")) {
            $header[0] = substr($header[0], 3);
        }
        if ($header !== $columns) {
            throw new LocalizedException(__('Expected CSV header %1.', implode(',', $columns)));
        }

        $rows = [];
        $size = 0;
        $line = 1;
        while (($cells = fgetcsv($stream, 65536, ',', '"', '')) !== false) {
            ++$line;
            if ($cells === [null]) {
                continue;
            }
            if (count($cells) !== count($columns)) {
                throw new LocalizedException(__('CSV row %1 has the wrong number of fields.', $line));
            }

            foreach ($cells as &$cell) {
                if (preg_match("~^'['=+@-]~", $cell) === 1) {
                    $cell = substr($cell, 1);
                }
                if (strpbrk($cell, "|\r\n") !== false) {
                    throw new LocalizedException(__('CSV row %1 contains a field separator or line break.', $line));
                }
            }
            unset($cell);

            $row = implode(' | ', $cells);
            $size += strlen($row) + 1;
            if ($size > 131072 || count($rows) === 250) {
                throw new LocalizedException(__('CSV exceeds the supported rule count or size.'));
            }
            $rows[] = $row;
        }
        if (!feof($stream)) {
            throw new LocalizedException(__('Unable to finish reading the CSV.'));
        }

        $value = implode("\n", $rows);
        $this->validate($type, $value);
        return $value;
    }

    /** @param resource $stream */
    public function write(string $type, string $value, $stream): void
    {
        $this->validate($type, $value);
        $this->writeRow($stream, $this->columns($type));
        foreach (preg_split('/\r\n|\r|\n/', $value) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $cells = array_map(static function (string $cell): string {
                $cell = trim($cell, " \t");
                return preg_match("~^['=+@-]~", $cell) === 1 ? "'" . $cell : $cell;
            }, explode('|', $line));
            $this->writeRow($stream, $cells);
        }
    }

    /** @return list<string> */
    private function columns(string $type): array
    {
        return self::COLUMNS[$type] ?? throw new LocalizedException(__('Unknown link rule type.'));
    }

    /** @param resource $stream @param list<string> $cells */
    private function writeRow($stream, array $cells): void
    {
        if (fputcsv($stream, $cells, ',', '"', '') === false) {
            throw new LocalizedException(__('Unable to write CSV output.'));
        }
    }
}
