<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Impact;

use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Bulk\Entities;
use KramKit\SeoSuite\Model\Bulk\Selection;
use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\EntityData;
use KramKit\SeoSuite\Model\Page\Indexing;
use KramKit\SeoSuite\Model\Page\ProductConditions;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use KramKit\SeoSuite\Model\Source\Robots;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

final class Preview
{
    public const SIZE = 20;
    public const MAX_BATCH = 250;

    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly Config $config,
        private readonly ScopeConfigInterface $scope,
        private readonly Rules $rules,
        private readonly ProductConditions $conditions,
        private readonly Composer $composer,
        private readonly Selection $selection,
        private readonly Source $source,
        private readonly Entities $entities,
        private readonly EntityData $data,
        private readonly Catalog $catalog,
        private readonly Scanner $scanner,
        private readonly ScanStorage $storage,
        private readonly Indexing $indexing
    ) {
    }

    public function run(
        int $storeId,
        string $type,
        string $ids,
        string $draft,
        int $after = 0,
        int $limit = self::SIZE,
        ?array $scan = null
    ): array {
        if (
            !in_array($type, ['product', 'category', 'cms'], true) || $storeId < 1 || $after < 0
            || strlen($draft) > 65535 || strlen($ids) > 512 || $limit < 1 || $limit > self::MAX_BATCH
        ) {
            throw new LocalizedException(__('Check the store view, page type and rule list.'));
        }
        $store = $this->stores->getStore($storeId);
        if (!$store instanceof Store || !$store->isActive()) {
            throw new LocalizedException(__('Select an active store view.'));
        }
        $selected = $this->selection->parse($type, $ids, null)['ids'];
        if (count($selected) > min($limit, self::SIZE) || ($selected && $after)) {
            throw new LocalizedException(__('Enter up to %1 IDs separated by commas.', min($limit, self::SIZE)));
        }
        if ($scan === null) {
            return $this->scanner->complete(
                $storeId,
                $draft,
                fn (array $job) => $this->run($storeId, $type, $ids, $draft, $after, $limit, $job)
            );
        }
        $scanId = (int) $scan['scan_id'];
        $rules = $this->rules->parse($draft, true);
        $this->conditions->validate($rules);
        $previous = $this->stores->getStore()->getId();
        $rows = [];
        $next = 0;
        try {
            $this->stores->setCurrentStore($storeId);
            foreach ($this->source->read($store, $type, $selected, true, false, $after) as $record) {
                if (count($rows) === $limit) {
                    $next = $rows[$limit - 1]['id'];
                    break;
                }
                $rows[] = $this->compare($store, $record, $draft, $rules);
            }
        } finally {
            $this->stores->setCurrentStore($previous);
        }
        return [
            'rows' => $this->storage->annotate($scanId, $type, $rows),
            'checked' => (int) $scan['checked'],
            'totals' => $this->storage->totals($scanId),
            'missing' => array_values(array_diff($selected, array_column($rows, 'id'))),
            'next' => $next,
            'enabled' => $this->config->enabled($storeId),
        ];
    }

    private function compare(Store $store, array $record, string $draft, array $rules): array
    {
        $storeId = (int) $store->getId();
        $id = (int) $record['entity_id'];
        $type = $record['entity_type'];
        $entity = $this->entities->load($type, $id, $storeId);
        [$type, $path] = $this->catalog->location($entity, $record, $storeId);
        $base = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK);
        [$ctx, $data, $original] = $this->data->build($entity, $store, $type, $path);
        $current = $this->composer->resolve($ctx, $data, $original, $storeId);
        [$ctx, $data] = $this->data->build($entity, $store, $type, $path, $draft);
        $trace = $this->composer->explain($ctx, $data, $original, $storeId, $rules);
        $ctx += ['base' => $base, 'url' => rtrim($base, '/') . $path, 'page' => 1,
            'identifier' => $entity->getData('identifier')];
        $overrides = [];
        $canonical = (string) $entity->getData('kramkit_seo_canonical');
        if (Rules::validUrl($canonical, true, true)) {
            $overrides['canonical'] = $canonical;
        }
        $robots = $entity->getData('kramkit_seo_robots');
        if (in_array($robots, Robots::VALUES, true)) {
            $overrides['robots'] = $robots;
        }
        if ($heading = $entity->getData('kramkit_seo_heading')) {
            $overrides['h1'] = Text::clean((string) $heading);
        }
        foreach (array_intersect_key($overrides, $trace['claims']) as $field => $value) {
            $trace['blocked'][$field] = 'override';
        }
        $defaults = Catalog::metadata($entity, $original, $data, []) + [
            'keywords' => Text::clean((string) $original['keywords']),
            'robots' => $this->indexing->robots($ctx) ?: (string) $this->scope->getValue(
                'design/search_engine_robots/default_robots',
                ScopeInterface::SCOPE_STORE,
                $storeId
            ),
            'cms_block' => '',
        ];
        if ($type === 'product') {
            $defaults['product_schema'] = $this->config->flag('markup/product', $storeId) ? 'enable' : 'disable';
        }
        $before = $this->effective($store, $ctx, $overrides + $current, $defaults);
        $after = $this->effective($store, $ctx, $overrides + $trace['output'], $defaults);
        if (!empty($trace['claims']['canonical']) && $after['canonical'] === '') {
            $trace['blocked']['canonical'] = 'suppressed';
        }
        return Comparison::row($id, $path, $before, $after, $trace);
    }

    private function effective(Store $store, array $ctx, array $output, array $defaults): array
    {
        $values = array_intersect_key($output, $defaults) + $defaults;
        $decision = $this->indexing->decision($store, $ctx, $output, $values['robots'], false);
        $values['canonical'] = (string) $decision['canonical'];
        return $values;
    }
}
