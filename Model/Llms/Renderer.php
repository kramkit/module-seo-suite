<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

class Renderer
{
    private const LABELS = [
        'categories' => 'Categories',
        'products' => 'Products',
        'pages' => 'Content Pages',
        'links' => 'Additional Links',
    ];
    private const DETAILS = ['SKU', 'Price from', 'Availability', 'Image'];

    public function render(
        array $sections,
        string $title,
        string $intro,
        string $contact,
        string $footer,
        bool $full,
        array $options = []
    ): string {
        $output = ['# ' . $this->text($title, 200)];
        if (trim($intro) !== '') {
            $output[] = '> ' . $this->text($intro, 600);
        }
        if (trim($contact) !== '') {
            $output[] = $this->text($contact, 400);
        }

        $seen = [];
        foreach (self::LABELS as $section => $label) {
            $rows = [];
            $label = trim((string) ($options['section_' . $section] ?? '')) ?: $label;
            $limit = $options[$full ? 'full_summary' : 'summary'] ?? '';
            $limit = $limit === '' ? ($full ? 2000 : 300) : max(0, min(10000, (int) $limit));
            foreach ($sections[$section] ?? [] as $entry) {
                $address = (string) ($entry['url'] ?? '');
                $title = $this->text($entry['title'] ?? '', 200);
                if ($title === '' || isset($seen[$address]) || !self::isWebUrl($address)) {
                    continue;
                }
                $seen[$address] = true;
                $summary = $this->text(($full ? $entry['full_summary'] ?? null : null) ?? $entry['summary'] ?? '', $limit);
                $link = '[' . $title . '](<' . $address . '>)';
                $rows[] = '- ' . $link . ($summary !== '' ? ' — ' . $summary : '');

                if ($full) {
                    foreach ([...self::DETAILS, ...array_keys($entry['details'] ?? [])] as $field) {
                        $value = $this->text($entry['details'][$field] ?? $entry[$field] ?? '', 400);
                        if ($value !== '') {
                            $rows[] = '  - ' . $this->text($field, 80) . ' — ' . $value;
                        }
                    }
                }
            }
            if ($rows !== []) {
                $output[] = '## ' . $this->text($label, 200) . "\n\n" . implode("\n", $rows);
            }
        }

        if (trim($footer) !== '') {
            $output[] = trim(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $footer));
        }

        return implode("\n\n", $output) . "\n";
    }

    private function text(string $value, int $limit): string
    {
        $value = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>|\{\{.*?\}\}~is', ' ', $value);
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
        $value = mb_substr($value, 0, $limit, 'UTF-8');
        return addcslashes($value, '\\`*_{}[]<>#|');
    }

    private static function isWebUrl(string $url): bool
    {
        if (!preg_match('~^https?://[^<>\s\\x5C]+$~iuD', $url)) {
            return false;
        }
        $parts = parse_url($url);
        return !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
    }
}
