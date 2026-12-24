<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Url;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

final class Address
{
    public function __construct(private readonly Config $config, private readonly StoreManagerInterface $stores)
    {
    }

    public function format(string $url, int $storeId): string
    {
        if ($url === '' || !$this->config->enabled($storeId)) {
            return $url;
        }
        $base = $this->stores->getStore($storeId)->getBaseUrl(UrlInterface::URL_TYPE_LINK);
        return self::normalize($url, $base, $this->config, $storeId);
    }

    public static function normalize(string $url, string $base, Config $config, int $storeId): string
    {
        $length = strcspn($url, '?#');
        $address = substr($url, 0, $length);
        if ($address === '' || str_starts_with($address, '//')) {
            return $url;
        }
        $root = rtrim($address, '/') === rtrim($base, '/') || $address === '/';
        if (!$root && preg_match('~^[a-z]+:~i', $address) && !str_starts_with($address, $base)) {
            return $url;
        }
        $mode = $config->value($root ? 'address/home' : 'address/slash', $storeId);
        if ($mode === 'directory') {
            $mode = str_contains(basename($address), '.') ? 'remove' : 'add';
        }
        $path = match ($mode) {
            'add' => rtrim($address, '/') . '/',
            'remove' => $address === '/' ? '/' : rtrim($address, '/'),
            default => $address
        };
        return $path . substr($url, $length);
    }

    /** @param string[] $paths */
    public static function choose(array $paths, string $mode): ?string
    {
        if (!$paths) {
            return null;
        }
        $deep = in_array($mode, ['deepest', 'shallowest'], true);
        $direction = in_array($mode, ['longest', 'deepest'], true) ? -1 : 1;
        $rank = static fn(string $path) => [
            $deep ? $direction * substr_count($path, '/') : 0,
            $direction * strlen($path), $path
        ];
        usort($paths, static fn(string $a, string $b) => $rank($a) <=> $rank($b));
        return $paths[0];
    }
}
