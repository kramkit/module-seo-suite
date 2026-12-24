<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Impact;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\ProductConditions;
use KramKit\SeoSuite\Model\Page\Rules;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

final class Scanner
{
    private const TYPES = ['product', 'category', 'cms'];

    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly Config $config,
        private readonly ProductConditions $conditions,
        private readonly Rules $rules,
        private readonly Catalog $catalog,
        private readonly ScanStorage $storage
    ) {
    }

    private function signature(int $id, string $draft): string
    {
        $parts = [$draft];
        foreach (['general/rules', 'general/overwrite', 'general/title_limit', 'general/description_limit'] as $path) {
            $parts[] = $this->config->value($path, $id);
        }
        foreach ([...self::TYPES, 'home'] as $kind) {
            foreach (array_keys(Comparison::FIELDS) as $field) {
                $parts[] = $this->config->value($kind . '/' . $field, $id);
            }
        }
        return hash('sha256', serialize($parts));
    }

    public function start(int $owner, int $storeId, string $draft): array
    {
        if ($storeId < 1 || strlen($draft) > 65535) {
            throw new LocalizedException(__('Check the store view, page type and rule list.'));
        }
        $store = $this->stores->getStore($storeId);
        if (!$store instanceof Store || !$store->isActive()) {
            throw new LocalizedException(__('Select an active store view.'));
        }
        $this->conditions->validate($this->rules->parse($draft, true));
        $token = $this->storage->start($owner, $storeId, $this->signature($storeId, $draft));
        return ['token' => $token, 'checked' => 0, 'done' => false];
    }

    public function step(int $owner, int $storeId, string $draft, string $token): array
    {
        $scan = $this->lookup($owner, $storeId, $draft, $token);
        $section = (int) $scan['section'];
        $checked = (int) $scan['checked'];
        if (!isset(self::TYPES[$section])) {
            return ['token' => $token, 'checked' => $checked, 'done' => true];
        }
        $previous = $this->stores->getStore()->getId();
        try {
            $this->stores->setCurrentStore($storeId);
            $chunk = $this->catalog->chunk(
                $this->stores->getStore($storeId),
                self::TYPES[$section],
                (int) $scan['cursor_id'],
                $draft,
                $this->rules->parse($draft, true),
                (int) $scan['scan_id']
            );
        } finally {
            $this->stores->setCurrentStore($previous);
        }
        if (!$chunk['next']) {
            ++$section;
        }
        $checked += $chunk['checked'];
        $done = $section === count(self::TYPES);
        $this->storage->advance($scan, $section, $chunk['next'], $checked, $chunk['values'], $done);
        return compact('token', 'checked', 'done');
    }

    public function ready(int $owner, int $storeId, string $draft, string $token): array
    {
        $scan = $this->lookup($owner, $storeId, $draft, $token);
        if ((int) $scan['section'] !== count(self::TYPES)) {
            throw new ScanExpired();
        }
        return $scan;
    }

    private function lookup(int $owner, int $storeId, string $draft, string $token): array
    {
        if (!preg_match('/^[0-9a-f]{64}$/D', $token) || $storeId < 1 || strlen($draft) > 65535) {
            throw new ScanExpired();
        }
        $scan = $this->storage->find($owner, $storeId, $token, $this->signature($storeId, $draft));
        if (!$this->stores->getStore($storeId)->isActive()) {
            throw new ScanExpired();
        }
        return $scan;
    }

    /** CLI and single-request callers own a private scan for the lifetime of the callback. */
    public function complete(int $storeId, string $draft, callable $consume): array
    {
        $token = $this->start(0, $storeId, $draft)['token'];
        try {
            do {
                $progress = $this->step(0, $storeId, $draft, $token);
            } while (!$progress['done']);
            return $consume($this->ready(0, $storeId, $draft, $token));
        } finally {
            $this->storage->cancel(0, $storeId, $token);
        }
    }
}
