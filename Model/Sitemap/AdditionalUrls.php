<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Llms\Discovery;
use KramKit\SeoSuite\Model\Url\Address;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

class AdditionalUrls
{
    public function __construct(
        private readonly Config $config,
        private readonly BlogUrls $blogs,
        private readonly Discovery $discovery,
        private readonly Address $address,
        private readonly StoreManagerInterface $stores
    ) {
    }

    /** @return array<int|string, string> */
    public function get(int $storeId): array
    {
        $paths = $this->normalized(Paths::parse($this->config->value('sitemap/extra', $storeId)), $storeId);
        $store = $this->stores->getStore($storeId);
        $base = rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_LINK, $store->isUrlSecure()), '/') . '/';
        $blogs = $this->blogs->get($storeId);
        $documents = $this->config->flag('llms_extra/sitemap', $storeId) ? $this->discovery->urls($storeId) : [];
        foreach ([$blogs, $documents] as $urls) {
            foreach ($urls as $url) {
                if (preg_match('~^https?://~i', $url)) {
                    if (!str_starts_with($url, $base)) {
                        continue;
                    }
                    $url = substr($url, strlen($base));
                }
                $paths += $this->normalized(Paths::parse($url), $storeId);
            }
        }
        return $paths;
    }

    /** @return array<int|string, string> */
    public function excluded(int $storeId): array
    {
        $paths = Paths::parse($this->config->value('sitemap/exclude', $storeId));
        return $paths + $this->normalized($paths, $storeId);
    }

    /** @return array<int|string, string> */
    private function normalized(array $paths, int $storeId): array
    {
        $normalized = [];
        foreach ($paths as $path) {
            $key = Paths::key($this->address->format($path, $storeId));
            $normalized[$key] = $key;
        }
        return $normalized;
    }
}
