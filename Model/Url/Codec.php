<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Url;

use KramKit\SeoSuite\Model\Link\StorePath;

final class Codec
{
    private const CODE = '~\A[a-z][a-z0-9_]{0,63}\z~D';
    private const SEGMENT = '~\A[a-z][a-z0-9-]{0,39}\z~D';
    private const OPTION = '~\A(?:[1-9][0-9]{0,9}|[0-9]{0,8}(?:\.[0-9]{1,4})?-[0-9]{0,8}(?:\.[0-9]{1,4})?)\z~D';
    private const PAGE = '~\A[1-9][0-9]{0,5}\z~D';

    /** @param array<string, array<string|int, string>> $aliases */
    public function __construct(
        private readonly StorePath $paths,
        public readonly string $filterSegment,
        public readonly string $pageSegment,
        private readonly array $aliases
    ) {
        if (!self::validSegment($filterSegment) || !self::validSegment($pageSegment) || $filterSegment === $pageSegment) {
            throw new \InvalidArgumentException('URL segments must be distinct lowercase slugs.');
        }
    }

    public static function validSegment(string $value): bool
    {
        return preg_match(self::SEGMENT, $value) === 1;
    }

    /** @return array<string, array<string|int, string>> */
    public static function parseAliases(string $value): array
    {
        $aliases = [];
        $count = 0;
        if (strlen($value) > 65536) {
            throw new \InvalidArgumentException('Filter aliases exceed the supported size.');
        }
        foreach (preg_split('/\r\n|\r|\n/', $value) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $fields = array_map('trim', explode('|', $line));
            if (count($fields) !== 3 || ++$count > 500) {
                throw new \InvalidArgumentException('Each alias needs an attribute, an option ID and a slug.');
            }
            [$code, $option, $slug] = $fields;
            if (
                preg_match(self::CODE, $code) !== 1 || preg_match('~\A[1-9][0-9]{0,9}\z~D', $option) !== 1
                || !self::validSegment($slug) || isset($aliases[$code][$option])
                || in_array($slug, $aliases[$code] ?? [], true)
            ) {
                throw new \InvalidArgumentException('Filter aliases must have unique option IDs and slugs per attribute.');
            }
            $aliases[$code][$option] = $slug;
        }
        return $aliases;
    }

    /**
     * @param array<string, mixed> $query
     * @param callable(string, string): bool $validFilter
     * @return array{path: string, query: array<string, mixed>}
     */
    public function encode(string $base, array $query, bool $filters, bool $pager, callable $validFilter): array
    {
        $path = $base;
        $pairs = [];
        if ($filters) {
            foreach ($query as $code => $raw) {
                if (
                    !is_string($code) || $code === $this->pageSegment || $code === 'p'
                    || !is_scalar($raw) || preg_match(self::CODE, $code) !== 1
                ) {
                    continue;
                }
                $value = (string) $raw;
                if (preg_match(self::OPTION, $value) === 1 && $validFilter($code, $value)) {
                    $pairs[$code] = $this->aliases[$code][$value] ?? $value;
                }
            }

            // Leave unusually complex filter combinations in Magento's query format.
            if ($pairs !== [] && count($pairs) <= 12) {
                ksort($pairs);
                $path = rtrim($path, '/') . '/' . $this->filterSegment;
                foreach ($pairs as $code => $slug) {
                    $path .= '/' . $code . '/' . $slug;
                    unset($query[$code]);
                }
            }
        }

        $page = $query['p'] ?? '';
        if ($pager && is_scalar($page) && preg_match(self::PAGE, (string) $page) === 1) {
            if ((int) $page > 1) {
                $path = rtrim($path, '/') . '/' . $this->pageSegment . '/' . $page;
            }
            unset($query['p']);
        }

        return ['path' => $path, 'query' => $query];
    }

    /**
     * @return list<array{base: string, filters: array<string, string>, page: ?string}>
     */
    public function decode(string $path): array
    {
        if (strlen($path) > 2048 || !$this->paths->isPublic($path)) {
            return [];
        }

        $page = null;
        $root = $path;
        $pattern = '~/' . preg_quote($this->pageSegment, '~') . '/([1-9][0-9]{0,5})\z~D';
        if (preg_match($pattern, $path, $match, PREG_OFFSET_CAPTURE) === 1) {
            $page = $match[1][0];
            $root = substr($path, 0, $match[0][1]);
        }

        $candidates = [];
        $marker = '/' . $this->filterSegment . '/';
        $pos = strrpos($root, $marker);
        if ($pos !== false && $pos > 0) {
            $base = substr($root, 0, $pos);
            $filters = $this->readFilters(substr($root, $pos + strlen($marker)));
            if ($filters !== [] && $this->paths->isPublic($base)) {
                $candidates[] = ['base' => $base, 'filters' => $filters, 'page' => $page];
            }
        }

        if ($page !== null && $this->paths->isPublic($root)) {
            $candidates[] = ['base' => $root, 'filters' => [], 'page' => $page];
        }

        return $candidates;
    }

    /** @return array<string, string> */
    private function readFilters(string $tail): array
    {
        $parts = explode('/', $tail);
        if (count($parts) % 2 !== 0 || count($parts) > 24) {
            return [];
        }

        $filters = [];
        for ($index = 0; $index < count($parts); $index += 2) {
            [$code, $slug] = [$parts[$index], $parts[$index + 1]];
            if (
                $code === $this->pageSegment || $code === 'p' || isset($filters[$code])
                || preg_match(self::CODE, $code) !== 1
            ) {
                return [];
            }

            $option = array_search($slug, $this->aliases[$code] ?? [], true);
            $value = $option === false ? $slug : (string) $option;
            if (preg_match(self::OPTION, $value) !== 1) {
                return [];
            }
            $filters[$code] = $value;
        }

        return $filters;
    }
}
