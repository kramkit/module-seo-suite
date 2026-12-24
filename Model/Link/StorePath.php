<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Link;

final class StorePath
{
    private const PROTECTED_ROUTES = [
        'admin', 'adminhtml', 'async', 'bulk', 'captcha', 'checkout', 'cron.php', 'customer',
        'downloadable', 'graphql', 'health_check.php', 'index.php', 'integration', 'media',
        'multishipping', 'oauth', 'payment', 'paypal', 'paypaluk', 'pub', 'quickorder',
        'recaptcha', 'rest', 'robots.txt', 'sales', 'salesguest', 'security', 'sendfriend',
        'setup', 'sitemap.xml', 'static', 'stores', 'vault', 'wishlist',
    ];

    private const PROTECTED_CATALOG_ROUTES = ['compare', 'product_compare', 'product_alert'];

    public function isPublic(string $path): bool
    {
        if (!$this->isPath($path)) {
            return false;
        }

        $segments = explode('/', strtolower(substr(rawurldecode($path), 1)));
        return !in_array($segments[0], self::PROTECTED_ROUTES, true)
            && !($segments[0] === 'catalog'
                && in_array($segments[1] ?? '', self::PROTECTED_CATALOG_ROUTES, true));
    }

    public function href(string $baseUrl, string $path): ?string
    {
        $basePath = parse_url($baseUrl, PHP_URL_PATH);
        if ($baseUrl === '' || $basePath === false || !$this->isPublic($path)) {
            return null;
        }

        $prefix = rtrim($basePath ?? '', '/');
        if ($prefix !== '' && !$this->isPath($prefix)) {
            return null;
        }

        return $prefix . $path;
    }

    private function isPath(string $path): bool
    {
        if (
            strlen($path) > 2048
            || preg_match('~\A/(?:[a-z0-9._\~/-]|%[a-f0-9]{2})*\z~i', $path) !== 1
            || stripos($path, '%2f') !== false
        ) {
            return false;
        }

        $decoded = rawurldecode($path);
        return preg_match('~\A/[\p{L}\p{M}\p{N}._\~ /-]*\z~u', $decoded) === 1
            && !str_contains($decoded, '//')
            && preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $decoded) === 0;
    }
}
