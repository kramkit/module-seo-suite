<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Link;

final class HtmlLinker
{
    private const TOKEN = <<<'REGEX'
~\G(?:<!--.*?-->|<(?<closing>/)?(?<tag>[a-z][a-z0-9:-]*)(?=[\s/>])(?:[^<>"']|"[^"]*"|'[^']*')*>|[^<]+|<(?![a-z!?/]))~is
REGEX;
    private const VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta',
        'param', 'source', 'track', 'wbr',
    ];
    private const RAW_ELEMENTS = ['iframe', 'noembed', 'noframes', 'noscript', 'script', 'style', 'textarea', 'title', 'xmp'];
    private const EXCLUDED_ELEMENTS = [
        'a', 'audio', 'button', 'canvas', 'code', 'datalist', 'form', 'head', 'label',
        'math', 'optgroup', 'option', 'plaintext', 'pre', 'select', 'svg', 'template', 'video',
    ];

    /**
     * @param list<array{phrase: string, href: string, max: int, title: string, target: string, rel: string, expand?: bool}> $rules
     */
    public function link(string $html, array $rules, int $limit): string
    {
        if ($limit <= 0 || !$rules || !mb_check_encoding($html, 'UTF-8')) {
            return $html;
        }

        $tokens = [];
        $text = [];
        $offset = 0;
        $stack = [];
        while ($offset < strlen($html)) {
            if (preg_match(self::TOKEN, $html, $match, PREG_UNMATCHED_AS_NULL, $offset) !== 1) {
                return $html;
            }

            $token = $match[0];
            $offset += strlen($token);
            $parent = end($stack);
            $tag = strtolower($match['tag'] ?? '');

            if ($tag === '') {
                if (
                    !str_starts_with($token, '<!--') && !($parent['excluded'] ?? false)
                    && !in_array($parent['tag'] ?? '', ['table', 'tbody', 'tfoot', 'thead', 'tr', 'colgroup'], true)
                    && trim($token) !== '' && !str_contains($token, '{{')
                ) {
                    $text[count($tokens)] = $this->decodeEntities($token);
                }

                $tokens[] = $token;
                continue;
            }

            $tokens[] = $token;
            if ($match['closing'] !== null) {
                if (($parent['tag'] ?? null) !== $tag || preg_match('~^</[a-z][a-z0-9:-]*\s*>$~iD', $token) !== 1) {
                    return $html;
                }
                array_pop($stack);
            } elseif (in_array($tag, self::RAW_ELEMENTS, true)) {
                if (preg_match('~</' . $tag . '\s*>~i', $html, $close, PREG_OFFSET_CAPTURE, $offset) !== 1) {
                    return $html;
                }
                $end = $close[0][1] + strlen($close[0][0]);
                $tokens[] = substr($html, $offset, $end - $offset);
                $offset = $end;
            } elseif (!in_array($tag, self::VOID_ELEMENTS, true)) {
                $foreign = in_array($tag, ['svg', 'math'], true) || ($parent['foreign'] ?? false);
                if ($foreign && str_ends_with($token, '/>')) {
                    continue;
                }

                $stack[] = [
                    'tag' => $tag,
                    'foreign' => $foreign,
                    'excluded' => ($parent['excluded'] ?? false) || in_array($tag, self::EXCLUDED_ELEMENTS, true),
                ];
            }
        }

        if ($stack) {
            return $html;
        }

        $edits = $this->findEdits($rules, $text, $limit);
        foreach ($edits as $index => $ranges) {
            krsort($ranges, SORT_NUMERIC);
            foreach ($ranges as $start => $edit) {
                $length = $edit['length'];
                $anchor = $this->anchor(substr($tokens[$index], $start, $length), $edit['rule']);
                $tokens[$index] = substr_replace($tokens[$index], $anchor, $start, $length);
            }
        }
        return implode('', $tokens);
    }

    /**
     * @param list<array{phrase: string, href: string, max: int, title: string, target: string, rel: string, expand?: bool}> $rules
     * @param array<int, array{string, list<array{start: int, end: int, delta: int}>}> $text
     * @return array<int, array<int, array{length: int, rule: array}>>
     */
    private function findEdits(array $rules, array $text, int $limit): array
    {
        $edits = [];
        foreach ($rules as $rule) {
            $count = 0;
            $pattern = $this->pattern($rule['phrase'], $rule['expand'] ?? false);
            foreach ($text as $index => [$rendered, $entities]) {
                $offset = 0;
                while (preg_match($pattern, $rendered, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
                    [$label, $start] = $match[0];
                    $offset = $start + strlen($label);
                    $sourceStart = $this->sourceOffset($start, $entities);
                    $sourceEnd = $this->sourceOffset($offset, $entities);
                    if (
                        $sourceStart === null || $sourceEnd === null
                        || $this->overlaps($sourceStart, $sourceEnd, $edits[$index] ?? [])
                    ) {
                        // Also look for matches starting within an overlapping phrase.
                        $offset = $start + strlen(mb_substr($label, 0, 1, 'UTF-8'));
                        continue;
                    }

                    $edits[$index][$sourceStart] = ['length' => $sourceEnd - $sourceStart, 'rule' => $rule];
                    if (--$limit === 0) {
                        return $edits;
                    }
                    if (++$count >= $rule['max']) {
                        break 2;
                    }
                }
            }
        }
        return $edits;
    }

    private function pattern(string $phrase, bool $expand): string
    {
        $word = '[\p{L}\p{M}\p{N}_]';
        $prefix = $expand && str_starts_with($phrase, '+') ? $word . '+' : '';
        $suffix = $expand && str_ends_with($phrase, '+') ? $word . '+' : '';
        $phrase = $expand ? trim($phrase, '+') : $phrase;
        return '~(?<!' . $word . ')' . $prefix . preg_quote($phrase, '~') . $suffix . '(?!' . $word . ')~iu';
    }

    /**
     * @return array{string, list<array{start: int, end: int, delta: int}>}
     */
    private function decodeEntities(string $text): array
    {
        preg_match_all('~&(?:\#[0-9]+;?|\#[xX][0-9a-fA-F]+;?|[a-zA-Z][a-zA-Z0-9]*;?)~', $text, $matches, PREG_OFFSET_CAPTURE);
        $decoded = '';
        $entities = [];
        $end = 0;
        foreach ($matches[0] as [$entity, $offset]) {
            $decoded .= substr($text, $end, $offset - $end);
            $start = strlen($decoded);
            $value = str_ends_with($entity, ';') ? html_entity_decode($entity, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $entity;
            // Treat unresolved entity-like text as indivisible.
            $decoded .= $value === $entity ? "\u{FFFD}" : $value;
            $entities[] = [
                'start' => $start,
                'end' => strlen($decoded),
                'delta' => strlen($entity) - (strlen($decoded) - $start),
            ];
            $end = $offset + strlen($entity);
        }

        return [$decoded . substr($text, $end), $entities];
    }

    /**
     * @param list<array{start: int, end: int, delta: int}> $entities
     */
    private function sourceOffset(int $offset, array $entities): ?int
    {
        $delta = 0;
        foreach ($entities as $entity) {
            if ($offset <= $entity['start']) {
                break;
            }
            if ($offset < $entity['end']) {
                return null;
            }
            $delta += $entity['delta'];
        }
        return $offset + $delta;
    }

    /** @param array<int, array{length: int, rule: array}> $edits */
    private function overlaps(int $start, int $end, array $edits): bool
    {
        foreach ($edits as $position => $edit) {
            if ($start < $position + $edit['length'] && $position < $end) {
                return true;
            }
        }
        return false;
    }

    /** @param array{href: string, title: string, target: string, rel: string} $rule */
    private function anchor(string $text, array $rule): string
    {
        $attributes = '';
        foreach (['href', 'title', 'target', 'rel'] as $name) {
            if ($rule[$name] !== '') {
                $attributes .= ' ' . $name . '="' . htmlspecialchars($rule[$name], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            }
        }
        return '<a' . $attributes . '>' . $text . '</a>';
    }
}
