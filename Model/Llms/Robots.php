<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

use Magento\Robots\Model\Robots as NativeRobots;
use Magento\Store\Model\StoreManagerInterface;

class Robots
{
    public function __construct(
        private readonly Settings $settings,
        private readonly PublicationStorage $storage,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function afterGetData(NativeRobots $subject, ?string $instructions): ?string
    {
        $store = $this->stores->getStore();
        $storeId = (int) $store->getId();
        if (!$this->settings->enabled($storeId) || !$this->settings->flag('robots', $storeId)) {
            return $instructions;
        }

        $baseUrl = Publisher::baseUrl($store);
        $snapshot = $this->storage->info($storeId);
        if (
            $snapshot === null || $snapshot['fingerprint'] !== $this->settings->fingerprint($storeId, $baseUrl)
            || preg_match('/[\r\n]/', $baseUrl)
        ) {
            return $instructions;
        }

        $content = rtrim((string) $instructions);
        foreach (Document::cases() as $document) {
            if (isset($snapshot['hashes'][$document->value]) && $this->settings->enabled($storeId, $document)) {
                $line = '# LLMS document ' . $baseUrl . $document->value;
                if (!in_array($line, preg_split('/\r\n|\r|\n/', $content), true)) {
                    $content .= ($content !== '' ? "\n" : '') . $line;
                }
            }
        }
        return $content;
    }
}
