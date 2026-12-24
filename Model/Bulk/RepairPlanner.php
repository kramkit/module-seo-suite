<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use KramKit\SeoSuite\Model\Audit\Limits;
use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Impact\Catalog;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\Rules;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

final class RepairPlanner
{
    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly Config $config,
        private readonly Catalog $catalog,
        private readonly Rules $rules,
        private readonly Composer $composer,
        private readonly Limits $limits,
        private readonly RepairIndex $index,
        private readonly Source $source,
        private readonly Entities $entities,
        private readonly Manifest $manifest
    ) {
    }

    public function preview(Store $store, array $input): array
    {
        $filter = new RepairFilter($input);
        $previous = $this->stores->getStore()->getId();
        try {
            $this->stores->setCurrentStore($store->getId());
            return $this->plan($store, $filter, !empty($input['more']));
        } finally {
            $this->stores->setCurrentStore($previous);
        }
    }

    public function verify(Store $store, array $plan): void
    {
        $fresh = $this->preview($store, $plan['repair']);
        if (!$plan['rows'] || $fresh['rows'] !== $plan['rows']) {
            throw self::stale();
        }
    }

    private function plan(Store $store, RepairFilter $filter, bool $legacy): array
    {
        $id = (int) $store->getId();
        $max = $this->limits($id);
        $result = $this->index->build($this->pages($store, $filter), $filter->options, $max, $legacy ? Manifest::MAX_ROWS : null);
        $rows = [];
        foreach ($result['rows'] as $row) {
            $rows[] = $this->snapshot($id, $row);
        }
        unset($result['rows']);
        return $this->manifest->create($id, (string) $store->getCode(), $store->getBaseUrl(), $rows)
            + ['repair' => $filter->options + $result];
    }

    public function limits(int $id): array
    {
        $limits = $this->limits->forStore($id);
        $max = [];
        foreach (['title' => 'meta_title', 'description' => 'meta_description', 'h1' => 'heading'] as $field => $code) {
            $length = $field === 'h1' ? 0 : (int) $this->config->value('general/' . $field . '_limit', $id);
            $max[$field] = min(255, $limits[$code][1], $length > 0 ? $length : 255);
        }
        return $max;
    }

    public function snapshot(int $id, array $row): array
    {
        $entity = $this->entities->load($row['type'], $row['id'], $id);
        $before = [];
        foreach ($row['after'] as $field => $value) {
            $snapshot = $this->entities->snapshot($entity, $row['type'], $field, $id, null);
            if ($snapshot === null || $snapshot['value'] !== $row['stored'][$field]) {
                throw self::stale();
            }
            $before[$field] = $snapshot;
        }
        $cms = in_array($row['type'], ['cms', 'home'], true);
        $assignments = $cms ? $this->source->cmsStoreIds($row['id']) : [];
        if ($cms && $assignments !== [$id]) {
            throw self::stale();
        }
        unset($row['stored']);
        return $row + ['before' => $before, 'shared' => false, 'cms_assignments' => $assignments];
    }

    public function pages(
        Store $store,
        RepairFilter $filter,
        ?string $kind = null,
        int $after = 0
    ): \Generator {
        $storeId = (int) $store->getId();
        $draft = $this->config->value('general/rules', $storeId);
        $rules = $this->rules->parse($draft, true);
        foreach ($this->catalog->pages($store, $draft, $rules, $kind, $after) as $page) {
            $record = $page['record'];
            $selected = $filter->matches($record);
            $type = $page['type'];
            $id = (int) $record['entity_id'];
            $data = $page['data'];
            $identifier = trim((string) ($type === 'product' ? $data['sku'] : $data['url_key']));
            if ($identifier === '' || mb_strlen($identifier) > 30) {
                $identifier = '#' . $id;
            }
            $stored = array_intersect_key($page['original'], $page['fields']);
            $blocked = [];
            if ($selected && empty($record['shared'])) {
                foreach ($filter->options['fields'] as $field) {
                    if ($this->controlled($page, $field, $storeId, $rules)) {
                        $blocked[$field] = true;
                    }
                }
            }
            yield [
                'type' => $type, 'id' => $id, 'name' => (string) $data['name'],
                'identifier' => $identifier, 'path' => $page['path'], 'shared' => !empty($record['shared']),
                'stored' => $stored, 'effective' => $page['fields'], 'selected' => $selected, 'blocked' => $blocked,
            ];
        }
    }

    /** Test a filled value. A missing-only template will yield to it, a replacement rule will not. */
    private function controlled(array $page, string $field, int $storeId, array $rules): bool
    {
        $original = $page['original'];
        $data = $page['data'];
        $original[$field] = 'Review';
        if ($field !== 'h1') {
            $data['meta_' . $field] = $original[$field];
        }
        $output = $this->composer->explain($page['ctx'], $data, $original, $storeId, $rules)['output'];
        $customHeading = $field === 'h1' && !empty($page['original']['h1'])
            && in_array($page['type'], ['product', 'category'], true);
        if (isset($output[$field]) && !$customHeading) {
            return true;
        }
        // Avoid silently changing a second field via a dependent metadata token.
        $before = $page['result'];
        unset($before[$field], $output[$field]);
        return $before !== $output;
    }

    private static function stale(): LocalizedException
    {
        return new LocalizedException(__('The catalog or rules changed. Preview the duplicate fixes again.'));
    }
}
