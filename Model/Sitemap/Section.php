<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Magento\Framework\Phrase;

enum Section: string
{
    case Categories = 'categories';
    case Products = 'products';
    case Pages = 'pages';

    public function entityType(): string
    {
        return match ($this) {
            self::Categories => 'category',
            self::Products => 'product',
            self::Pages => 'cms',
        };
    }

    public function label(): Phrase
    {
        return match ($this) {
            self::Categories => __('Categories'),
            self::Products => __('Products'),
            self::Pages => __('Content Pages'),
        };
    }
}
