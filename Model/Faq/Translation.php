<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\Store;

class Translation
{
    public function __construct(
        private readonly Management $management,
        private readonly Config $config,
        private readonly TranslationClient $client,
        private readonly Settings $settings,
        private readonly LockManagerInterface $lock
    ) {
    }

    public function enabled(int $storeId): bool
    {
        return $storeId > 0 && $this->config->enabled($storeId)
            && $this->config->flag('faq/enabled', $storeId)
            && $this->config->flag('faq/translation_drafts', $storeId)
            && $this->config->flag('draft/enabled', $storeId);
    }

    public function draft(Store $store, string $kind, int $id): array
    {
        $storeId = (int) $store->getId();
        if (!$store->getIsActive() || !$this->enabled($storeId)) {
            throw new LocalizedException(__('FAQ translation drafts are disabled for this store view.'));
        }

        $provider = $this->config->value('draft/provider', $storeId);
        $key = in_array($provider, ['openai', 'gemini'], true)
            ? trim($this->config->value('draft/' . $provider . '_key', $storeId))
            : '';
        if ($key === '') {
            throw new LocalizedException(__('Configure an approved text provider for this store view.'));
        }
        $row = $this->management->find($kind, $id);
        if ($row === false) {
            throw new LocalizedException(__('This FAQ record no longer exists.'));
        }
        if ((int) $row['store_id'] !== 0 && (int) $row['store_id'] !== $storeId) {
            throw new LocalizedException(__('This FAQ record is restricted to a different store view.'));
        }
        $source = (string) ($row['title'] ?? $row['content']);
        $current = $row['translations'][$storeId] ?? null;
        $lockName = 'kramkit_faq_translate_' . $kind . '_' . $id . '_' . $storeId;
        if (!$this->lock->lock($lockName, 0)) {
            throw new LocalizedException(__('This FAQ translation is already being prepared.'));
        }

        try {
            $limit = $kind === 'answer' ? 5000 : 255;
            $settings = $this->settings->translation(
                $storeId,
                (string) $store->getConfig('general/locale/code'),
                $source,
                $limit
            );
            $response = trim($this->client->write($provider, $key, $settings));
            $response = (string) preg_replace('/^\x60{3}(?:json)?\s*|\s*\x60{3}$/i', '', $response);
            $translated = Fields::plain(json_decode($response), $limit);
            return [
                'kind' => $kind, 'id' => $id, 'store_id' => $storeId,
                'source' => $source, 'current' => $current, 'translated' => $translated,
            ];
        } finally {
            $this->lock->unlock($lockName);
        }
    }
}
