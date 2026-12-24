<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Cms\Model\Page;
use Magento\Framework\Filter\TranslitUrl;

class Fields
{
    public const TYPES = ['product', 'category', 'cms', 'home'];
    public const KEYS = ['title', 'description', 'keywords', 'h1', 'body', 'short', 'alt', 'url_key'];

    private const COMMON = [
        'title' => 'meta_title', 'description' => 'meta_description', 'keywords' => 'meta_keywords',
        'h1' => 'kramkit_seo_heading', 'body' => 'description', 'url_key' => 'url_key',
    ];

    public function __construct(private readonly TranslitUrl $slug)
    {
    }

    public function code(string $type, string $field): ?string
    {
        return match ($type) {
            'product' => ([
                'keywords' => 'meta_keyword',
                'short' => 'short_description',
                'alt' => 'image_label',
            ] + self::COMMON)[$field] ?? null,
            'category' => self::COMMON[$field] ?? null,
            'cms', 'home' => ([
                'h1' => 'content_heading',
                'body' => 'content',
                'url_key' => $type === 'cms' ? 'identifier' : null,
            ] + self::COMMON)[$field] ?? null,
            default => null,
        };
    }

    public function value(string $type, string $field, string $value): ?string
    {
        if ($this->code($type, $field) === null) {
            return null;
        }

        if ($field === 'url_key') {
            $slug = $this->slug->filter($value);
            return is_string($slug) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)
                && strlen($slug) <= 120 && ($type !== 'cms' || strlen($slug) >= 2) ? $slug : null;
        }
        if (in_array($field, ['body', 'short'], true)) {
            return htmlspecialchars($value, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        }
        if (in_array($field, ['title', 'description', 'h1', 'alt'], true)) {
            return mb_substr($value, 0, 255, 'UTF-8');
        }

        return $value;
    }

    public function raw(Product|Category|Page $entity, string $type, string $field): ?string
    {
        $code = $this->code($type, $field);
        return $code !== null && $entity->getData($code) !== null ? (string) $entity->getData($code) : null;
    }

    public static function galleryField(int $id, string $file): string
    {
        return 'gallery:' . $id . ':' . $file;
    }
}
