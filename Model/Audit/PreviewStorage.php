<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Magento\Backend\Model\Session;
use Magento\Framework\Exception\LocalizedException;

class PreviewStorage
{
    private const KEY = 'kramkit_seo_metadata_preview';
    private const TTL = 600;

    public function __construct(private readonly Session $session)
    {
    }

    public function store(int $storeId, array $changes): void
    {
        $this->session->setData(self::KEY, [
            'store' => $storeId,
            'changes' => $changes,
            'token' => bin2hex(random_bytes(32)),
            'expires_at' => time() + self::TTL,
        ]);
    }

    public function current(): array
    {
        $state = $this->session->getData(self::KEY);
        return is_array($state) && ($state['expires_at'] ?? 0) >= time() ? $state : [];
    }

    public function consume(mixed $token, bool $confirmShared, bool $confirmDefault = false): array
    {
        $state = $this->current();
        if ($state === [] || !is_string($token) || !hash_equals($state['token'], $token)) {
            throw new LocalizedException(__('This metadata preview has expired. Preview the changes again.'));
        }

        if ((int) $state['store'] === 0 && !$confirmDefault) {
            throw new LocalizedException(__('Confirm the changes to default category metadata.'));
        }

        if (!$confirmShared && in_array(true, array_column($state['changes'], 'shared'), true)) {
            throw new LocalizedException(__('Confirm the changes to CMS pages shared by other store views.'));
        }

        $this->session->getData(self::KEY, true);
        return $state;
    }
}
