<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Link;

use Magento\Framework\Exception\LocalizedException;

final class External
{
    public static function hosts(string $list): array
    {
        $hosts = [];
        foreach (preg_split('/[\s,]+/', strtolower(trim($list)), -1, PREG_SPLIT_NO_EMPTY) as $host) {
            if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                || !preg_match('/\.[a-z]{2,63}$/D', $host) || count($hosts) >= 100) {
                throw new LocalizedException(__('Use exact domain names without a scheme, path or wildcard.'));
            }
            $hosts[$host] = true;
        }
        return $hosts;
    }

    public static function valid(string $url): bool
    {
        return strlen($url) <= 2048 && str_starts_with($url, 'https://')
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && !preg_match('/[\s<>"\'\\\\\x00-\x1f]|%(?![0-9a-f]{2})/i', $url)
            && !preg_match('/[\x00-\x1f\x7f\\\\]/', rawurldecode($url))
            && !array_intersect(['user', 'pass', 'port'], array_keys(parse_url($url)));
    }

    public static function allowed(string $url, string $list, string $base): bool
    {
        if (!self::valid($url)) {
            return false;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return $host !== strtolower((string) parse_url($base, PHP_URL_HOST)) && isset(self::hosts($list)[$host]);
    }
}
