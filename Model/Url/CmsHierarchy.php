<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Url;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Rules;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

final class CmsHierarchy
{
    private array $paths = [];
    private array $scope = [];

    public function __construct(
        private readonly Config $config,
        private readonly ScopeConfigInterface $settings,
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function path(int $pageId, string $identifier, int $storeId): string
    {
        $this->preload([$pageId], $storeId);
        return $this->paths[$storeId][$pageId] ?? ltrim($identifier, '/');
    }

    public function preload(array $ids, int $storeId): void
    {
        $missing = array_diff(array_unique(array_map('intval', $ids)), array_keys($this->paths[$storeId] ?? []));
        if (!$missing || !$this->config->enabled($storeId)) {
            return;
        }
        $this->paths[$storeId] ??= [];
        $this->paths[$storeId] += array_fill_keys($missing, null);
        $mode = $this->config->value('address/cms', $storeId) ?: 'auto';
        if ($mode === 'off') {
            return;
        }
        $manual = Rules::decode($this->config->value('address/cms_paths', $storeId), false);
        $preference = $this->config->value('address/preference', $storeId);
        foreach ($missing as $id) {
            if (isset($manual[$id])) {
                $this->paths[$storeId][$id] = ltrim(Address::choose((array) $manual[$id], $preference) ?? '', '/');
            }
        }
        if (!$this->settings->isSetFlag('cms/hierarchy/enabled', ScopeInterface::SCOPE_STORE, $storeId)) {
            return;
        }
        $table = $this->resource->getTableName('magento_versionscms_hierarchy_node');
        $pages = $this->resource->getTableName('cms_page');
        $db = $this->resource->getConnection();
        if (!isset($this->scope[$storeId])) {
            if (!$db->isTableExists($table) || ($mode === 'auto' && !$db->tableColumnExists($pages, 'website_root'))) {
                return;
            }
            $websiteId = (int) $this->stores->getStore($storeId)->getWebsiteId();
            $this->scope[$storeId] = ['default', 0];
            foreach (['store' => $storeId, 'website' => $websiteId] as $kind => $owner) {
                $exists = $db->select()->from($table, ['node_id'])->where('scope = ?', $kind)
                    ->where('scope_id = ?', $owner)->where('level = 0')->limit(1);
                if ($db->fetchOne($exists)) {
                    $this->scope[$storeId] = [$kind, $owner];
                    break;
                }
            }
        }
        [$kind, $owner] = $this->scope[$storeId];
        $query = $db->select()->from(['n' => $table], ['page_id', 'request_url'])
            ->where('n.scope = ?', $kind)->where('n.scope_id = ?', $owner)
            ->where('n.level > 0')->where('n.page_id IN (?)', $missing)
            ->order(['n.level ASC', 'n.sort_order ASC', 'n.node_id ASC']);
        if ($mode === 'auto') {
            $query->joinInner(['p' => $pages], 'p.page_id = n.page_id', [])->where('p.website_root = 0');
        }
        $candidates = [];
        foreach ($db->fetchAll($query) as $row) {
            $path = ltrim((string) $row['request_url'], '/');
            if ($path !== '' && Rules::validUrl('/' . $path, false, true)) {
                $candidates[(int) $row['page_id']][] = $path;
            }
        }
        foreach ($candidates as $id => $choices) {
            $this->paths[$storeId][$id] ??= self::preferred($choices, $preference);
        }
    }

    /** Ties keep the tree order. */
    public static function preferred(array $choices, string $preference): ?string
    {
        $best = null;
        foreach ($choices as $choice) {
            if ($best === null || ($preference === 'longest' ? strlen($choice) > strlen($best) : strlen($choice) < strlen($best))) {
                $best = $choice;
            }
        }
        return $best;
    }
}
