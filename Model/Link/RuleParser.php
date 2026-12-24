<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Link;

use Magento\Framework\Exception\LocalizedException;

final class RuleParser
{
    public const WINDOWS = ['', '_self', '_blank'];

    private const MAX_RULES = 250;
    private const RELATIONS = ['nofollow', 'noopener', 'noreferrer', 'sponsored', 'ugc'];

    public function __construct(private readonly StorePath $paths)
    {
    }

    /**
     * @return array<string, array{target: string, status: int}>
     * @throws LocalizedException
     */
    public function parseRedirects(string $value): array
    {
        $rules = [];
        $sources = [];
        foreach ($this->rows($value, 3) as $line => [$source, $target, $status]) {
            $this->requirePublicPath($source, $line);
            $this->requirePublicPath($target, $line);
            if (!in_array($status, ['301', '302'], true)) {
                throw new LocalizedException(__('Line %1 must use redirect status 301 or 302.', $line));
            }

            $key = $this->comparisonPath($source);
            if (isset($sources[$key])) {
                throw new LocalizedException(__('Line %1 repeats a redirect source path.', $line));
            }

            $sources[$key] = ['target' => $this->comparisonPath($target), 'line' => $line];
            $rules[$source] = ['target' => $target, 'status' => (int) $status];
        }

        $this->requireAcyclic($sources);
        return $rules;
    }

    /**
     * @return array<string, string>
     * @throws LocalizedException
     */
    public function parseKeywords(string $value): array
    {
        $rules = [];
        $phrases = [];
        foreach ($this->rows($value, 2) as $line => [$phrase, $target]) {
            $this->requirePhrase($phrase, $line);
            $this->requirePublicPath($target, $line);
            $key = mb_convert_case($phrase, MB_CASE_FOLD, 'UTF-8');
            if (isset($phrases[$key])) {
                throw new LocalizedException(__('Line %1 repeats a crosslink phrase.', $line));
            }

            $phrases[$key] = true;
            $rules[$phrase] = $target;
        }
        return $rules;
    }

    /** @return list<array{source: string, target: string, status: int, priority: int, from: string, until: string, enabled: bool}> */
    public function parseAdvancedRedirects(string $value): array
    {
        $rules = [];
        $duplicates = [];
        $edges = [];
        foreach ($this->rows($value, 7) as $line => [$source, $target, $code, $priority, $from, $until, $enabled]) {
            $this->requireSelector($source, $line);
            if (!str_starts_with($target, 'external:') || !External::valid(substr($target, 9))) {
                $this->requireSelector($target, $line);
            }
            if ($this->comparisonPath($source) === $this->comparisonPath($target)) {
                throw new LocalizedException(__('Line %1 points to itself.', $line));
            }
            if (!in_array($code, ['301', '302'], true) || !in_array($enabled, ['', '0', '1'], true)) {
                throw new LocalizedException(__('Line %1 has an invalid redirect status or enabled value.', $line));
            }
            if (!$this->isDate($from) || !$this->isDate($until) || ($from !== '' && $until !== '' && $from > $until)) {
                throw new LocalizedException(__('Line %1 must use a valid YYYY-MM-DD date range.', $line));
            }

            $priority = $this->number($priority, 50, 100, $line);
            $key = implode('|', [$this->comparisonPath($source), $priority, $from, $until]);
            if (isset($duplicates[$key])) {
                throw new LocalizedException(__('Line %1 repeats a redirect source, priority and date range.', $line));
            }
            $duplicates[$key] = true;
            if ($enabled !== '0') {
                $edges[$this->comparisonPath($source)][$this->comparisonPath($target)] = $line;
            }

            $rules[] = [
                'source' => $source,
                'target' => $target,
                'status' => (int) $code,
                'priority' => $priority,
                'from' => $from,
                'until' => $until,
                'enabled' => $enabled !== '0',
            ];
        }
        $visited = [];
        foreach (array_keys($edges) as $source) {
            $this->walkEdges($source, $edges, [], $visited);
        }
        usort($rules, static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);
        return $rules;
    }

    /** @return list<array{phrase: string, target: string, priority: int, max: int, title: string, window: string, rel: string, scopes: list<string>, exclusions: list<string>}> */
    public function parseAdvancedKeywords(string $value): array
    {
        $rules = [];
        foreach ($this->rows($value, 9) as $line => [$phrase, $target, $scope, $priority, $max, $title, $window, $rel, $exclude]) {
            $this->requirePhrase($phrase, $line);
            if (!str_starts_with($target, 'external:') || !External::valid(substr($target, 9))) {
                $this->requireSelector($target, $line);
            }
            if (preg_match('~\A[^\p{C}]{0,255}\z~u', $title) !== 1) {
                throw new LocalizedException(__('Line %1 has an invalid link title.', $line));
            }
            if (!in_array($window, self::WINDOWS, true)) {
                throw new LocalizedException(__('Line %1 has an invalid link target window.', $line));
            }
            $scopes = $this->list($scope);
            foreach ($scopes as $item) {
                if (preg_match('~\A(?:product:(?:\*|[a-z][a-z0-9_]*)|category:description|cms:(?:page|block)|landing:content)\z~D', $item) !== 1) {
                    throw new LocalizedException(__('Line %1 has an invalid content scope.', $line));
                }
            }

            $exclusions = $this->list($exclude);
            foreach ($exclusions as $path) {
                $this->requirePublicPath($path, $line);
            }

            $rules[] = [
                'phrase' => $phrase,
                'target' => $target,
                'priority' => $this->number($priority, 50, 100, $line),
                'max' => $this->number($max, 1, 50, $line),
                'title' => $title,
                'window' => $window,
                'rel' => self::linkRelations($rel, $window, $line),
                'scopes' => $scopes,
                'exclusions' => $exclusions,
            ];
        }
        usort($rules, static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);
        return $rules;
    }

    public static function linkRelations(string $value, string $window, ?int $line = null): string
    {
        $relations = trim($value) === '' ? [] : array_map('trim', explode(',', $value));
        if (array_diff($relations, self::RELATIONS)) {
            throw new LocalizedException(
                $line === null ? __('Enter supported link relations separated by commas.')
                    : __('Line %1 has an unsupported link relation.', $line)
            );
        }
        if ($window === '_blank') {
            $relations[] = 'noopener';
        }
        return implode(' ', array_unique($relations));
    }

    /**
     * @return iterable<int, list<string>>
     */
    private function rows(string $value, int $fields): iterable
    {
        if (strlen($value) > 131072 || !mb_check_encoding($value, 'UTF-8')) {
            throw new LocalizedException(__('Link rules must be valid UTF-8 and fit in 128 KiB.'));
        }

        $count = 0;
        foreach (preg_split('/\r\n|\r|\n/', $value) as $index => $text) {
            $line = $index + 1;
            $text = trim($text, " \t");
            if ($text === '') {
                continue;
            }
            if (++$count > self::MAX_RULES) {
                throw new LocalizedException(__('At most %1 link rules are supported.', self::MAX_RULES));
            }

            $columns = array_map(static fn (string $column): string => trim($column, " \t"), explode('|', $text));
            if (count($columns) !== $fields) {
                throw new LocalizedException(__('Line %1 must contain %2 fields separated by |.', $line, $fields));
            }

            yield $line => $columns;
        }
    }

    private function requirePublicPath(string $path, int $line): void
    {
        if (!$this->paths->isPublic($path)) {
            throw new LocalizedException(__('Line %1 must use a public path relative to the store.', $line));
        }
    }

    private function requireSelector(string $selector, int $line): void
    {
        if (preg_match('~\A(?:product:[^\p{C}/]{1,64}|category:[1-9][0-9]{0,9}|cms:[a-zA-Z0-9_-]{1,100})\z~u', $selector) !== 1) {
            $this->requirePublicPath($selector, $line);
        }
    }

    private function requirePhrase(string $phrase, int $line): void
    {
        if (
            preg_match('~\A[^<>\p{C}]{1,160}\z~u', $phrase) !== 1
            || preg_match('~[\p{L}\p{N}]~u', $phrase) !== 1
        ) {
            throw new LocalizedException(__('Line %1 must contain a plain keyword or phrase.', $line));
        }
    }

    /** @return list<string> */
    private function list(string $text): array
    {
        return $text === '' ? [] : array_map('trim', explode(',', $text));
    }

    private function number(string $value, int $default, int $max, int $line): int
    {
        if ($value === '') {
            return $default;
        }
        if (!ctype_digit($value) || (int) $value > $max) {
            throw new LocalizedException(__('Line %1 requires a number between 0 and %2.', $line, $max));
        }
        return (int) $value;
    }

    private function isDate(string $value): bool
    {
        return $value === '' || (preg_match('~\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z~', $value) === 1
            && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)));
    }

    private function comparisonPath(string $path): string
    {
        // Check aliases for cycles without changing exact runtime path matching.
        return rtrim(rawurldecode($path), '/') ?: '/';
    }

    /**
     * @param array<string, array{target: string, line: int}> $sources
     */
    private function requireAcyclic(array $sources): void
    {
        $visited = [];
        foreach ($sources as $source => $rule) {
            $chain = [];
            $current = $source;
            while (isset($sources[$current]) && !isset($visited[$current])) {
                if (isset($chain[$current])) {
                    throw new LocalizedException(__('Line %1 leads to a redirect cycle.', $rule['line']));
                }
                $chain[$current] = true;
                $current = $sources[$current]['target'];
            }
            $visited += $chain;
        }
    }

    /**
     * @param array<string, array<string, int>> $edges
     * @param array<string, true> $chain
     * @param array<string, true> $visited
     */
    private function walkEdges(string $source, array $edges, array $chain, array &$visited): void
    {
        if (isset($visited[$source])) {
            return;
        }
        $chain[$source] = true;
        foreach ($edges[$source] ?? [] as $target => $line) {
            if (isset($chain[$target])) {
                throw new LocalizedException(__('Line %1 leads to a redirect cycle.', $line));
            }
            $this->walkEdges($target, $edges, $chain, $visited);
        }
        $visited[$source] = true;
    }
}
