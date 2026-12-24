<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page\Markup;

use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Catalog\Helper\Data;
use Magento\Store\Model\Store;

final class Breadcrumbs
{
    public function __construct(private readonly Data $catalog)
    {
    }

    public function node(Store $store, array $ctx, string $title, string $url, string $base): ?array
    {
        if (($ctx['native_breadcrumbs'] ?? false) || in_array($ctx['type'] ?? null, ['home', 'search'], true)) {
            return null;
        }

        $crumbs = $ctx['breadcrumbs'] ?? null;
        if ($crumbs === null) {
            $crumbs = [['name' => (string) $store->getName(), 'url' => $base]];
            if (in_array($ctx['type'] ?? '', ['product', 'category', 'filtered'], true)) {
                foreach ($this->catalog->getBreadcrumbPath() as $crumb) {
                    if (!empty($crumb['link'])) {
                        $crumbs[] = ['name' => (string) $crumb['label'], 'url' => (string) $crumb['link']];
                    }
                }
            }
            $crumbs[] = ['name' => $title, 'url' => $url];
        }
        if (!is_array($crumbs)) {
            return null;
        }

        $list = $seen = [];
        foreach (array_slice($crumbs, 0, 30) as $crumb) {
            if (!is_array($crumb) || !is_string($crumb['name'] ?? null) || !is_string($crumb['url'] ?? null)) {
                continue;
            }

            $name = Text::clean($crumb['name']);
            $href = $crumb['url'];
            if ($name === '' || !self::publicUrl($href) || isset($seen[$href])) {
                continue;
            }
            $seen[$href] = true;
            $list[] = ['@type' => 'ListItem', 'position' => count($list) + 1, 'name' => $name, 'item' => $href];
        }

        return count($list) >= 2 ? [
            '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumbs', 'itemListElement' => $list,
        ] : null;
    }

    public static function publicUrl(string $url): bool
    {
        $base = preg_split('/[?#]/', $url, 2)[0];
        return Rules::validUrl($base, true, false) && strlen($url) <= 2048
            && !preg_match('~[\s<>"\x27\\\\\x00-\x1f]|%(?![0-9a-f]{2})~i', $url)
            && !preg_match('~[\x00-\x1f\\\\]~', rawurldecode($url));
    }
}
