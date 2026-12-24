<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

use KramKit\SeoSuite\Model\Config;

class Settings
{
    private const FINGERPRINT_FIELDS = [
        'enabled', 'full', 'manifest', 'title', 'intro', 'contact', 'footer', 'links', 'links_only', 'limit',
        'products', 'categories', 'pages', 'only_salable', 'full_sku', 'full_price', 'full_availability', 'full_image',
        'exclude_products', 'exclude_categories', 'exclude_pages',
    ];

    private const EXTRA = [
        'on_change','interval','retention','reviewed','gzip','header','sitemap','jsonld',
        'section_categories','section_products','section_pages','section_links','limit_products','limit_pages',
        'limit_categories','summary','full_summary','product_source','full_product_source','category_source',
        'full_category_source','fallback','category_labels','order','stock_label','attributes'
    ];

    public function __construct(private readonly Config $config, private readonly \Magento\Framework\Module\Manager $modules)
    {
    }

    public function enabled(int $storeId, Document $document = Document::Index): bool
    {
        return $this->config->enabled($storeId) && $this->flag('enabled', $storeId)
            && (!$this->modules->isEnabled('Magento_CatalogPermissions') || $this->flag('reviewed', $storeId))
            && match ($document) {
                Document::Index => true,
                Document::Full => $this->flag('full', $storeId),
                Document::Manifest => $this->flag('manifest', $storeId),
            };
    }

    public function fingerprint(int $storeId, string $baseUrl): string
    {
        $values = [$storeId, $baseUrl];
        foreach ([...self::FINGERPRINT_FIELDS, ...array_slice(self::EXTRA, 8)] as $field) {
            $values[] = $this->value($field, $storeId);
        }
        foreach (['address/slash','address/cms','address/preference','address/cms_paths','general/rules','indexing/patterns','indexing/action_robots',
            'address/domain','address/product','address/parents','indexing/target_store','indexing/parent'] as $key) {
            $values[] = $this->config->value($key, $storeId);
        }
        return hash('sha256', serialize($values));
    }

    public function flag(string $field, int $storeId): bool
    {
        return $this->config->flag((in_array($field, self::EXTRA, true) ? 'llms_extra/' : 'llms/') . $field, $storeId);
    }

    public function value(string $field, int $storeId): string
    {
        return $this->config->value((in_array($field, self::EXTRA, true) ? 'llms_extra/' : 'llms/') . $field, $storeId);
    }

    public function limit(int $storeId): int
    {
        return min(1000, max(1, (int) ($this->value('limit', $storeId) ?: '100')));
    }

    public function refreshHours(int $storeId): int
    {
        return min(168, max(1, (int) ($this->value('refresh_hours', $storeId) ?: '24')));
    }
}
