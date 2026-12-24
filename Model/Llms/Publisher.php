<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

use Magento\Framework\App\Area;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\Store;

class Publisher
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Collector $collector,
        private readonly Renderer $renderer,
        private readonly PublicationStorage $storage,
        private readonly LockManagerInterface $locks,
        private readonly Emulation $emulation,
        private readonly \Magento\Framework\App\Cache\TypeListInterface $cache
    ) {
    }

    public function preview(Store $store): array
    {
        return $this->settings->enabled((int) $store->getId()) ? $this->build($store, self::baseUrl($store), time()) : [];
    }

    public function publish(Store $store, bool $force = false): bool
    {
        $storeId = (int) $store->getId();
        if ($storeId <= 0 || !$store->isActive() || !$this->settings->enabled($storeId)) {
            return false;
        }
        $baseUrl = self::baseUrl($store);
        $fingerprint = $this->settings->fingerprint($storeId, $baseUrl);
        $lock = 'kramkit_seo_llms_' . $storeId;
        if (!$this->locks->lock($lock, 0)) {
            if ($force) {
                throw new LocalizedException(__('An LLMS publication is already running for store %1.', $store->getCode()));
            }
            return false;
        }

        try {
            if (!$force && !$this->isDue($storeId, $fingerprint)) {
                return false;
            }
            $before = $this->storage->info($storeId);
            $pending = $before['pending'] ?? null;
            $created = time();
            $documents = $this->build($store, $baseUrl, $created);
            $this->storage->save($storeId, $created, $fingerprint, $documents, $pending);
            if (($before['fingerprint'] ?? null) !== $fingerprint
                && ($this->settings->flag('header', $storeId) || $this->settings->flag('jsonld', $storeId))) {
                $this->cache->cleanType('full_page');
            }
            return true;
        } finally {
            $this->locks->unlock($lock);
        }
    }

    public static function baseUrl(Store $store): string
    {
        return rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_LINK, $store->isFrontUrlSecure()), '/') . '/';
    }

    private function isDue(int $storeId, string $fingerprint): bool
    {
        $current = $this->storage->info($storeId);
        $minutes = $this->settings->value('interval', $storeId);
        return $current === null || $current['fingerprint'] !== $fingerprint
            || (!empty($current['pending']) && $this->settings->flag('on_change', $storeId)
                && $current['created'] <= time() - ($minutes === '' ? 60 : (int) $minutes) * 60)
            || $current['created'] <= time() - ($this->settings->refreshHours($storeId) * 3600);
    }

    /** @return array<string, string> */
    private function build(Store $store, string $baseUrl, int $created): array
    {
        $storeId = (int) $store->getId();
        $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
        try {
            $sections = $this->collector->get($store);
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }

        $title = trim($this->settings->value('title', $storeId)) ?: (string) $store->getFrontendName();
        $intro = $this->settings->value('intro', $storeId);
        $contact = $this->settings->value('contact', $storeId);
        $footer = $this->settings->value('footer', $storeId);
        $options = [];
        foreach (['section_products','section_pages','section_categories','section_links','summary','full_summary'] as $key) {
            $options[$key] = $this->settings->value($key, $storeId);
        }
        $documents = [Document::Index->value => $this->renderer->render($sections, $title, $intro, $contact, $footer, false, $options)];
        if ($this->settings->enabled($storeId, Document::Full)) {
            $documents[Document::Full->value] = $this->renderer->render($sections, $title, $intro, $contact, $footer, true, $options);
        }
        if ($this->settings->enabled($storeId, Document::Manifest)) {
            $resources = [];
            foreach ($documents as $path => $contents) {
                $resources[] = ['url' => $baseUrl . $path, 'bytes' => strlen($contents), 'sha256' => hash('sha256', $contents)];
            }
            $documents[Document::Manifest->value] = json_encode([
                'store' => $store->getCode(),
                'generated_at' => gmdate(DATE_ATOM, $created),
                'documents' => $resources,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
        }

        return $documents;
    }
}
