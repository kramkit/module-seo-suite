<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin;

use Magento\Framework\View\Layout;

final class FaqOutput
{
    private const START = '<script type="application/ld+json" data-kk-faq="1">';
    private const END = '</script>';

    public static function script(array $schema): string
    {
        return $schema === [] ? '' : self::START . json_encode(
            ['@context' => 'https://schema.org'] + $schema,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
            | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ) . self::END;
    }

    public function afterGetOutput(Layout $subject, string $result): string
    {
        return self::combine($result);
    }

    /** Merge only our complete fragments, including ones from the block cache. */
    public static function combine(string $html): string
    {
        $first = strpos($html, self::START);
        if ($first === false || strpos($html, self::START, $first + 1) === false) {
            return $html;
        }

        $cursor = $first;
        $tail = '';
        $questions = $answers = [];
        $schema = ['@type' => 'FAQPage'];
        while (($start = strpos($html, self::START, $cursor)) !== false) {
            $body = $start + strlen(self::START);
            $end = strpos($html, self::END, $body);
            if ($end === false) {
                return $html;
            }
            $node = json_decode(substr($html, $body, $end - $body), true, 12);
            if (($node['@type'] ?? null) !== 'FAQPage' || !is_array($node['mainEntity'] ?? null)) {
                return $html;
            }
            if (is_string($node['@id'] ?? null)) {
                $schema['@id'] = $node['@id'];
            }
            foreach ($node['mainEntity'] as $entry) {
                $name = $entry['name'] ?? null;
                $text = $entry['acceptedAnswer']['text'] ?? null;
                if (!is_string($name) || !is_string($text)) {
                    return $html;
                }
                $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)), 'UTF-8');
                $questions[$key] ??= $name;
                $answers[$key][trim($text)] = $text;
            }
            $tail .= substr($html, $cursor, $start - $cursor);
            $cursor = $end + strlen(self::END);
        }
        foreach ($questions as $key => $name) {
            $schema['mainEntity'][] = [
                '@type' => 'Question', 'name' => $name,
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => implode("\n\n", $answers[$key])],
            ];
        }
        return substr($html, 0, $first) . self::script($schema) . $tail . substr($html, $cursor);
    }
}
