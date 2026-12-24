<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Link;

use KramKit\SeoSuite\Model\Config;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;

final class DeletedRedirects
{
    public const TABLE = 'kramkit_seo_deleted_redirect';

    public function __construct(
        private readonly Config $config,
        private readonly ResourceConnection $resources,
        private readonly StoreManagerInterface $stores,
        private readonly UrlFinderInterface $rewrites,
        private readonly StorePath $paths,
        private readonly EntityPaths $entities,
        private readonly RuleParser $parser
    ) {
    }

    public function capture(Product $product): void
    {
        $connection = $this->resources->getConnection();
        if ((int) $product->getId() <= 0 || $connection->getTransactionLevel() === 0) {
            return;
        }

        $stores = [];
        foreach ($this->stores->getStores() as $store) {
            $storeId = (int) $store->getId();
            if ($storeId > 0 && $store->getIsActive() && $this->enabled($storeId)) {
                $stores[$storeId] = [
                    'category' => $this->fallbackCategory($product, $storeId),
                    'expires' => gmdate('Y-m-d H:i:s', time() + $this->retention($storeId) * 86400),
                ];
            }
        }
        if ($stores === []) {
            return;
        }

        $rewrites = $this->rewrites->findAllByData([
            UrlRewrite::ENTITY_TYPE => 'product',
            UrlRewrite::ENTITY_ID => (int) $product->getId(),
            UrlRewrite::REDIRECT_TYPE => 0,
            UrlRewrite::STORE_ID => array_keys($stores),
        ]);

        $rows = [];
        foreach ($rewrites as $rewrite) {
            $storeId = (int) $rewrite->getStoreId();
            if (!isset($stores[$storeId])) {
                continue;
            }

            $path = (string) $rewrite->getRequestPath();
            if ($path === '' || strlen($path) > 255 || !$this->paths->isPublic('/' . $path)) {
                continue;
            }

            $categoryId = $this->rewriteCategory($rewrite);
            $fallback = $stores[$storeId]['category'];
            if ($categoryId <= 0 && $fallback <= 0) {
                continue;
            }

            $rows[] = [
                'store_id' => $storeId,
                'request_path' => $path,
                'category_id' => $categoryId,
                'fallback_category_id' => $fallback,
                'expires_at' => $stores[$storeId]['expires'],
                'revision' => bin2hex(random_bytes(16)),
            ];
        }

        if ($rows !== []) {
            $connection->insertOnDuplicate(
                $this->resources->getTableName(self::TABLE),
                $rows,
                ['category_id', 'fallback_category_id', 'expires_at', 'revision']
            );
        }
    }

    /** @return array{url: string, status: int, revision: string}|null */
    public function destination(string $path, int $storeId, string $baseUrl): ?array
    {
        if ($path === '/' || !$this->paths->isPublic($path) || !$this->enabled($storeId)) {
            return null;
        }

        $requestPath = substr($path, 1);
        $connection = $this->resources->getConnection();
        $row = $connection->fetchRow(
            $connection->select()->from($this->resources->getTableName(self::TABLE))
                ->where('store_id = ?', $storeId)
                ->where('request_path = ?', $requestPath)
                ->where('is_active = ?', 1)
                ->where('expires_at > ?', gmdate('Y-m-d H:i:s'))
        );

        if (
            !$row || $row['request_path'] !== $requestPath || $this->rewrites->findOneByData([
            UrlRewrite::REQUEST_PATH => $requestPath,
            UrlRewrite::STORE_ID => $storeId,
            ]) !== null
        ) {
            return null;
        }

        $primary = (int) $row['category_id'];
        $fallback = (int) $row['fallback_category_id'];
        $priority = $this->config->value('links/deleted_mode', $storeId) === 'priority';
        $override = (int) $row['override_category_id'];
        $candidates = $override > 0 ? [$override] : ($priority ? [$fallback, $primary] : [$primary, $fallback]);
        foreach (array_unique($candidates) as $categoryId) {
            $target = $this->categoryTarget($path, $categoryId, $storeId);
            if ($target === null) {
                continue;
            }

            $href = $this->paths->href($baseUrl, $target);
            if ($href !== null) {
                $code = $this->config->value('links/deleted_status', $storeId) === '302' ? 302 : 301;
                return ['url' => $href, 'status' => $code, 'revision' => $row['revision']];
            }
        }
        return null;
    }

    public function categoryTarget(string $source, int $categoryId, int $storeId): ?string
    {
        $category = $this->entities->resolve('category:' . $categoryId, $storeId);
        if (
            $category === null || $category['path'] === $source
            || $this->hasManualSource($category['path'], $categoryId, $storeId)
        ) {
            return null;
        }

        return $category['path'];
    }

    public function recordHit(string $path, int $storeId, string $revision): void
    {
        $this->resources->getConnection()->update(
            $this->resources->getTableName(self::TABLE),
            [
                'hit_count' => new \Zend_Db_Expr('LEAST(hit_count + 1, 4294967295)'),
                'last_hit_at' => new \Zend_Db_Expr('UTC_TIMESTAMP()'),
            ],
            [
                'store_id = ?' => $storeId,
                'request_path = ?' => substr($path, 1),
                'revision = ?' => $revision,
                'is_active = ?' => 1,
                'expires_at > ?' => gmdate('Y-m-d H:i:s'),
            ]
        );
    }

    public function purge(): void
    {
        $connection = $this->resources->getConnection();
        $now = gmdate('Y-m-d H:i:s');
        foreach ($this->stores->getStores() as $store) {
            $storeId = (int) $store->getId();
            if ($storeId > 0 && $this->enabled($storeId)) {
                $connection->delete($this->resources->getTableName(self::TABLE), [
                    'store_id = ?' => $storeId,
                    'expires_at <= ?' => $now,
                ]);
            }
        }
    }

    private function enabled(int $storeId): bool
    {
        return $this->config->enabled($storeId) && $this->config->flag('links/deleted_enabled', $storeId);
    }

    private function retention(int $storeId): int
    {
        $days = (int) $this->config->value('links/deleted_retention', $storeId);
        return $days >= 30 && $days <= 365 ? $days : 30;
    }

    private function fallbackCategory(Product $product, int $storeId): int
    {
        $preferred = (int) $this->config->value('links/deleted_priority', $storeId);
        $assigned = array_map('intval', $product->getCategoryIds());
        sort($assigned, SORT_NUMERIC);
        foreach (array_unique([$preferred, ...$assigned]) as $categoryId) {
            if ($categoryId > 0 && $this->entities->resolve('category:' . $categoryId, $storeId) !== null) {
                return $categoryId;
            }
        }
        return 0;
    }

    private function rewriteCategory(UrlRewrite $rewrite): int
    {
        $data = $rewrite->getMetadata();
        if (is_array($data) && !empty($data['category_id'])) {
            return (int) $data['category_id'];
        }

        return preg_match('~(?:^|/)category/([0-9]+)(?:/|$)~D', (string) $rewrite->getTargetPath(), $match) === 1
            ? (int) $match[1]
            : 0;
    }

    private function hasManualSource(string $path, int $categoryId, int $storeId): bool
    {
        $simple = $this->parser->parseRedirects($this->config->value('links/redirects', $storeId));
        if (isset($simple[$path])) {
            return true;
        }

        $today = gmdate('Y-m-d');
        $advanced = $this->parser->parseAdvancedRedirects($this->config->value('links/advanced_redirects', $storeId));
        foreach ($advanced as $rule) {
            if (
                $rule['enabled'] && in_array($rule['source'], [$path, 'category:' . $categoryId], true)
                && ($rule['from'] === '' || $rule['from'] <= $today)
                && ($rule['until'] === '' || $rule['until'] >= $today)
            ) {
                return true;
            }
        }
        return false;
    }
}
