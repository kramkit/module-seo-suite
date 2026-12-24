<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page;

use Magento\Framework\Exception\LocalizedException;

/** Plain text only. Never evaluate Magento directives or use arbitrary model getters. */
final class Text
{
    private const TOKEN = '~\{([a-z][a-z0-9_.]*(?:\|[a-z][a-z0-9_.]*)*)\}~';
    private const KEYS = [
        'name', 'sku', 'store', 'website', 'category', 'path', 'page', 'filters', 'currency', 'price',
        'description', 'short_description', 'meta_title', 'meta_description', 'meta_keywords', 'id', 'url_key'
    ];
    private const IMAGE_KEYS = ['image.position', 'image.role', 'image.roles', 'image.label', 'image.file'];

    public function validate(string $template, bool $gallery = false): void
    {
        if (mb_strlen($template) > 8192 || preg_match('/[<>]/', $template)) {
            throw new LocalizedException(__('Use a plain text template up to 8192 characters.'));
        }
        $left = preg_replace_callback(self::TOKEN, static function (array $match) use ($gallery): string {
            foreach (explode('|', $match[1]) as $token) {
                if (!in_array($token, self::KEYS, true) && !preg_match('/^attr\.[a-z][a-z0-9_]{0,59}$/D', $token)
                    && !($gallery && in_array($token, self::IMAGE_KEYS, true))
                ) {
                    throw new LocalizedException(__('Unknown SEO variable "%1".', $token));
                }
            }
            return '';
        }, $template);
        $left = preg_replace('/\[\[[^\[\]]*]]|\(\([^()]+\|\|[^()]+\)\)/u', '', (string) $left);
        if (preg_match('/[{}]|\[\[|]]|\(\(|\)\)/u', (string) $left)) {
            throw new LocalizedException(__('Check brackets and variable names in the SEO template.'));
        }
    }

    public function render(string $template, array $data, int $max = 0, bool $gallery = false): string
    {
        $this->validate($template, $gallery);
        $value = static function (array $m) use ($data): string {
            foreach (explode('|', $m[1]) as $key) {
                $word = self::clean((string) ($data[$key] ?? ''));
                if ($word !== '') {
                    return $word;
                }
            }
            return '';
        };
        // Stable alternatives give the same entity the same text across cache misses.
        $template = preg_replace_callback('~\(\(([^()]+\|\|[^()]+)\)\)~u', static function ($m) use ($data) {
            $options = explode('||', $m[1]);
            return $options[crc32(($data['id'] ?? '') . $m[1]) % count($options)];
        }, $template);
        $template = preg_replace_callback('~\[\[([^\[\]]*)]]~u', static function ($m) use ($value) {
            preg_match_all(self::TOKEN, $m[1], $tokens, PREG_SET_ORDER);
            foreach ($tokens as $token) {
                if ($value($token) === '') {
                    return '';
                }
            }
            return $m[1];
        }, (string) $template);
        $result = self::clean((string) preg_replace_callback(self::TOKEN, $value, (string) $template));
        return $max > 0 ? rtrim(mb_substr($result, 0, $max)) : $result;
    }

    public static function clean(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1>|\{\{.*?}}~isu', ' ', $text);
        return trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', strip_tags((string) $text)));
    }
}
