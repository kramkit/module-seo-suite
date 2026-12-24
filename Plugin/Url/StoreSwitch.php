<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Url;

use KramKit\SeoSuite\Model\Link\StorePath;
use KramKit\SeoSuite\Model\Url\CatalogRoute;
use KramKit\SeoSuite\Model\Url\Settings;
use Magento\Store\Api\Data\StoreInterface;
use Magento\UrlRewrite\Model\StoreSwitcher\RewriteUrl;

final class StoreSwitch
{
    public function __construct(
        private readonly Settings $settings,
        private readonly StorePath $paths,
        private readonly CatalogRoute $catalog
    ) {
    }

    /** @return array{StoreInterface, StoreInterface, string}|null */
    public function beforeSwitch(
        RewriteUrl $subject,
        StoreInterface $source,
        StoreInterface $target,
        string $redirectUrl
    ): ?array {
        $storeId = (int) $source->getId();
        $options = $this->settings->options($storeId);
        $incoming = parse_url($redirectUrl);
        if (
            $options === null || !is_array($incoming) || !isset($incoming['host'], $incoming['path'], $incoming['scheme'])
            || isset($incoming['user']) || isset($incoming['pass'])
        ) {
            return null;
        }

        foreach ([$target, $source] as $store) {
            $base = parse_url((string) $store->getBaseUrl());
            if (
                !is_array($base) || !isset($base['host'], $base['scheme'])
                || strcasecmp($incoming['host'], $base['host']) !== 0
                || ($incoming['port'] ?? null) !== ($base['port'] ?? null)
                || $incoming['scheme'] !== $base['scheme']
            ) {
                continue;
            }

            $prefix = rtrim($base['path'] ?? '/', '/');
            if (!str_starts_with($incoming['path'], $prefix . '/')) {
                continue;
            }

            $path = substr($incoming['path'], strlen($prefix));
            if ($this->catalog->lookup($path, $storeId) !== null) {
                return null;
            }

            foreach ($options['codec']->decode($path) as $candidate) {
                if (
                    $this->catalog->isCategory($this->catalog->lookup($candidate['base'], $storeId))
                    && $this->paths->isPublic($candidate['base'])
                ) {
                    return [
                        $source,
                        $target,
                        rtrim((string) $target->getBaseUrl(), '/') . $candidate['base'],
                    ];
                }
            }
        }

        return null;
    }
}
