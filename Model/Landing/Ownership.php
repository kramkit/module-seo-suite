<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Landing;

use Magento\Cms\Model\Page;

final class Ownership
{
    private const PREFIX = '<!-- kramkit-seo-profile:1:';

    public function prefix(int $storeId): string
    {
        return self::PREFIX . $storeId . ':';
    }

    public function identify(Page $page, int $storeId): ?string
    {
        return $this->marker($page, $storeId)[1] ?? null;
    }

    public function stamp(int $storeId, string $identity, array $fields): string
    {
        return $this->prefix($storeId) . $identity . ':' . $this->fingerprint($identity, $storeId, $fields)
            . " -->\n" . $fields['content'];
    }

    public function unchanged(Page $page, int $storeId): bool
    {
        $marker = $this->marker($page, $storeId);
        if ($marker === null) {
            return false;
        }
        $fields = [
            'identifier' => (string) $page->getIdentifier(),
            'title' => (string) $page->getTitle(),
            'content_heading' => (string) $page->getContentHeading(),
            'meta_title' => (string) $page->getMetaTitle(),
            'meta_description' => (string) $page->getMetaDescription(),
            'meta_keywords' => (string) $page->getMetaKeywords(),
            'content' => substr((string) $page->getContent(), strlen($marker[0])),
            'is_active' => (bool) $page->isActive(),
            'page_layout' => (string) $page->getPageLayout(),
        ];
        return hash_equals($marker[2], $this->fingerprint($marker[1], $storeId, $fields));
    }

    private function marker(Page $page, int $storeId): ?array
    {
        $prefix = preg_quote($this->prefix($storeId), '/');
        $pattern = '/\A' . $prefix . '((?:landing|brand):[a-z0-9-]{1,64}):([a-f0-9]{64}) -->\n/';
        return preg_match($pattern, (string) $page->getContent(), $match) ? $match : null;
    }

    private function fingerprint(string $identity, int $storeId, array $fields): string
    {
        ksort($fields);
        return hash('sha256', json_encode([$storeId, $identity, $fields], JSON_THROW_ON_ERROR));
    }
}
