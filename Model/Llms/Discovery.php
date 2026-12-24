<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

use Magento\Store\Model\StoreManagerInterface;

final class Discovery
{
    public function __construct(
        private readonly Settings $settings,
        private readonly PublicationStorage $storage,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function urls(int $storeId): array
    {
        if (!$this->settings->enabled($storeId)) {
            return [];
        }
        $base = Publisher::baseUrl($this->stores->getStore($storeId));
        $meta = $this->storage->info($storeId);
        if (!$meta || $meta['fingerprint'] !== $this->settings->fingerprint($storeId, $base)) {
            return [];
        }
        $urls = [];
        foreach ([Document::Index, Document::Full] as $file) {
            if (isset($meta['hashes'][$file->value]) && $this->settings->enabled($storeId, $file)) {
                $urls[] = $base . $file->value;
            }
        }
        return $urls;
    }
}
