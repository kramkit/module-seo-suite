<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Url;

use KramKit\SeoSuite\Model\Link\StorePath;
use Magento\Store\Model\Store;

final class FriendlyLinks
{
    public function __construct(
        private readonly Settings $settings,
        private readonly CatalogRoute $catalog,
        private readonly StorePath $paths
    ) {
    }

    public function rewrite(string $url, Store $store): string
    {
        $storeId = (int) $store->getId();
        $options = $this->settings->options($storeId);
        if ($options === null || $options['reverse'] || (!$options['filters'] && !$options['pager'])) {
            return $url;
        }

        $base = (string) $store->getBaseUrl();
        $baseParts = parse_url($base);
        $parts = parse_url(str_replace('&amp;', '&', $url));
        if (
            !is_array($baseParts) || !is_array($parts) || !isset($parts['path']) || empty($parts['query'])
            || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['host']) && (strcasecmp($parts['host'], $baseParts['host'] ?? '') !== 0
                || ($parts['port'] ?? null) !== ($baseParts['port'] ?? null)
                || ($parts['scheme'] ?? null) !== ($baseParts['scheme'] ?? null)))
        ) {
            return $url;
        }

        $prefix = '/' . trim($baseParts['path'] ?? '', '/');
        $prefix = $prefix === '/' ? '' : $prefix;
        if (!str_starts_with($parts['path'], $prefix . '/')) {
            return $url;
        }

        $path = substr($parts['path'], strlen($prefix));
        if (!$this->catalog->isCategory($this->catalog->lookup($path, $storeId))) {
            return $url;
        }

        parse_str($parts['query'], $query);
        $converted = $options['codec']->encode($path, $query, $options['filters'], $options['pager'], $this->catalog->validFilter(...));
        if ($converted['path'] === $path && $converted['query'] === $query) {
            return $url;
        }

        $href = $this->paths->href($base, $converted['path']);
        if ($href === null || ($converted['path'] !== $path && $this->catalog->lookup($converted['path'], $storeId) !== null)) {
            return $url;
        }

        $tail = $converted['query'] === [] ? '' : '?' . http_build_query($converted['query'], '', '&', PHP_QUERY_RFC3986);
        if (isset($parts['fragment'])) {
            $tail .= '#' . $parts['fragment'];
        }
        if (str_contains($url, '&amp;')) {
            $tail = str_replace('&', '&amp;', $tail);
        }
        if (isset($parts['host'], $parts['scheme'])) {
            $authority = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
            return $authority . $href . $tail;
        }

        return $href . $tail;
    }
}
