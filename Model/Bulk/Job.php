<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use KramKit\SeoSuite\Model\Audit\CacheTags;
use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Audit\WriteMetadata;
use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\EntityData;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Cms\Model\Page;
use Magento\Framework\App\Area;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\State;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class Job
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $stores,
        private readonly State $state,
        private readonly Source $source,
        private readonly EntityData $data,
        private readonly Composer $composer,
        private readonly Entities $entities,
        private readonly Fields $fields,
        private readonly Paths $paths,
        private readonly Manifest $manifest,
        private readonly LockManagerInterface $lock,
        private readonly CacheInterface $cache,
        private readonly ManagerInterface $events,
        private readonly LoggerInterface $logger,
        private readonly WriteMetadata $metadata
    ) {
    }

    /**
     * @param list<int> $ids
     * @return array{plan: array, more: bool}
     */
    public function preview(
        Store $store,
        ?string $type,
        array $ids,
        ?int $attributeSet,
        bool $fillOnly,
        bool $scheduled = false,
        bool $allowSharedCms = false,
        ?array $allowedFields = null
    ): array {
        return $this->inStore($store, function () use ($store, $type, $ids, $attributeSet, $fillOnly, $scheduled, $allowSharedCms, $allowedFields): array {
            $storeId = (int) $store->getId();
            $rows = [];
            $proposedPaths = [];
            $sourceType = $type === 'home' ? 'cms' : $type;
            $more = false;

            foreach ($this->source->read($store, $sourceType, $ids) as $row) {
                $shared = !empty($row['shared']);
                if (($shared && !$allowSharedCms) || ($attributeSet !== null && $row['entity_type'] !== 'product')) {
                    continue;
                }
                $entity = $this->entities->load($row['entity_type'], $row['entity_id'], $storeId);
                $kind = $entity instanceof Page ? $this->paths->cmsType($entity, $storeId) : $row['entity_type'];
                if (
                    ($type !== null && $type !== $kind)
                    || ($attributeSet !== null && (int) $entity->getData('attribute_set_id') !== $attributeSet)
                ) {
                    continue;
                }
                $path = $kind === 'home' ? '/' : '/' . ltrim((string) ($row['request_path'] ?? ''), '/');
                $change = $this->change($entity, $kind, $store, $path, $fillOnly, $scheduled, $shared, $allowedFields ?? Fields::KEYS);
                if ($change === []) {
                    continue;
                }
                if (count($rows) === Manifest::MAX_ROWS) {
                    $more = true;
                    break;
                }
                if (isset($change['after']['url_key'])) {
                    $target = $this->paths->assertAvailable($entity, $change['after']['url_key'], $storeId);
                    if (isset($proposedPaths[$target])) {
                        throw new LocalizedException(__('More than one template targets the URL path %1.', $target));
                    }
                    $proposedPaths[$target] = true;
                }
                $rows[] = $change;
            }

            return [
                'plan' => $this->manifest->create($storeId, (string) $store->getCode(), $store->getBaseUrl(), $rows),
                'more' => $more,
            ];
        });
    }

    /** @return array{changed: int, unchanged: int, refreshed: bool} */
    public function apply(Store $store, array $plan, bool $restore = false, ?callable $review = null): array
    {
        $this->manifest->validate($plan);
        if (isset($plan['repair']) !== ($review !== null)) {
            throw new LocalizedException(__('The template plan is invalid.'));
        }
        $storeId = (int) $store->getId();
        if (
            $plan['store_id'] !== $storeId || $plan['store_code'] !== $store->getCode()
            || $plan['base_url'] !== $store->getBaseUrl()
        ) {
            throw new LocalizedException(__('The template plan belongs to a different store view or base URL.'));
        }
        if (!$restore && (!$this->config->enabled($storeId) || !$this->config->flag('bulk/enabled', $storeId))) {
            throw new LocalizedException(__('Saved template updates are disabled for this store view.'));
        }
        $mutex = 'kramkit_seo_templates_' . $storeId;
        if (!$this->lock->lock($mutex, 0)) {
            throw new LocalizedException(__('Another template update is running for this store view.'));
        }

        try {
            $changed = $this->inStore($store, fn (): array => $this->entities->transaction(
                function () use ($store, $plan, $restore, $review): array {
                    if ($review !== null) {
                        $review();
                    }
                    return $this->writePlan($store, $plan['rows'], $restore, $review !== null);
                }
            ));
            $result = [
                'changed' => count($changed),
                'unchanged' => count($plan['rows']) - count($changed),
                'refreshed' => $changed === [] || ($review === null
                    ? $this->refresh($changed)
                    : $this->metadata->refresh(array_map(fn (array $row) => [
                        'entity_type' => $row['type'] === 'home' ? 'cms' : $row['type'],
                        'entity_id' => $row['id'],
                        'after' => $this->repairCodes($row['type'], $row['after']),
                    ], $changed))),
            ];
            $this->logger->info('SEO template plan finished.', [
                'store_id' => $storeId,
                'operation' => $restore ? 'restore' : 'apply',
                'previewed_at' => $plan['created_at'] ?? null,
            ] + $result);

            return $result;
        } finally {
            $this->lock->unlock($mutex);
        }
    }

    public function scheduledEnabled(Store $store): bool
    {
        $storeId = (int) $store->getId();
        return $this->config->enabled($storeId) && $this->config->flag('bulk/enabled', $storeId)
            && $this->config->flag('bulk/cron_enabled', $storeId);
    }

    private function change(
        Product|Category|Page $entity,
        string $type,
        Store $store,
        string $path,
        bool $fillOnly,
        bool $scheduled,
        bool $shared,
        array $allowedFields
    ): array {
        $storeId = (int) $store->getId();
        [$context, $data, $original] = $this->data->build($entity, $store, $type, $path);
        $image = $entity instanceof Product ? $this->entities->image($entity) : null;
        $original['alt'] = $image['label'] ?? null;
        $original['h1'] = $this->fields->raw($entity, $type, 'h1');
        $output = $this->composer->resolve($context, $data, $original, $storeId, $scheduled);
        $before = [];
        $after = [];
        $gallery = [];
        if ($entity instanceof Product && in_array('alt', $allowedFields, true)) {
            [$baseLabel, $gallery] = $this->galleryChanges(
                $entity,
                $storeId,
                $context,
                $data,
                $image['id'] ?? null,
                $output['alt'] ?? null,
                $fillOnly,
                $scheduled
            );
            $output['alt'] = $baseLabel;
        }

        foreach ($allowedFields as $field) {
            if (!isset($output[$field]) || ($shared && $field === 'url_key')) {
                continue;
            }
            $target = $this->fields->value($type, $field, $output[$field]);
            $current = $this->entities->snapshot($entity, $type, $field, $storeId, $image);
            if (
                $target === null || $current === null || $current['value'] === $target
                || ($fillOnly && trim((string) $current['value']) !== '')
            ) {
                continue;
            }
            if ($field === 'url_key' && trim((string) $current['value']) === '') {
                // Require an existing URL key so there is an exact rewrite to restore.
                continue;
            }
            $before[$field] = $current;
            $after[$field] = $target;
        }

        if ($after === [] && $gallery === []) {
            return [];
        }
        return [
            'type' => $type,
            'id' => (int) $entity->getId(),
            'image_id' => $image['id'] ?? null,
            'shared' => $shared,
            'cms_assignments' => $entity instanceof Page ? $this->source->cmsStoreIds((int) $entity->getId()) : [],
            'before' => $before,
            'after' => $after,
        ] + ($gallery === [] ? [] : ['gallery' => $gallery]);
    }

    /**
     * @return array{?string, list<array{id:int,file:string,position:int,roles:list<string>,before:array{value:?string,local:bool},after:string}>}
     */
    private function galleryChanges(
        Product $product,
        int $storeId,
        array $context,
        array $data,
        ?int $baseId,
        ?string $baseLabel,
        bool $fillOnly,
        bool $scheduled
    ): array {
        $images = $this->entities->gallery($product);
        if ($images === []) {
            return [$baseLabel, []];
        }
        $labels = $this->composer->galleryLabels($context, $data, array_values($images), $storeId, $baseLabel, $scheduled);
        $gallery = [];
        foreach ($images as $id => $image) {
            $file = $image['file'];
            $label = $labels[$file] ?? null;
            if ($id === $baseId) {
                $baseLabel = $label;
                continue;
            }
            if ($label === null) {
                continue;
            }

            $target = $this->fields->value('product', 'alt', $label);
            if ($target === null || $target === $image['label'] || ($fillOnly && trim($image['label']) !== '')) {
                continue;
            }
            $current = $this->entities->gallerySnapshot($product, $id, $file, $storeId);
            if ($current === null || (string) $current['value'] !== $image['label']) {
                throw new LocalizedException(__('Gallery image %1 changed during preview. Preview the plan again.', $file));
            }
            $gallery[] = [
                'id' => $id, 'file' => $file, 'position' => $image['position'], 'roles' => $image['roles'],
                'before' => $current, 'after' => $target,
            ];
        }
        return [$baseLabel, $gallery];
    }

    private function repairCodes(string $type, array $values): array
    {
        $fields = [];
        foreach ($values as $field => $value) {
            if (!in_array($field, ['title', 'description', 'h1'], true)) {
                throw new LocalizedException(__('The template plan is invalid.'));
            }
            $fields[$this->fields->code($type, $field)] = $value;
        }
        return $fields;
    }

    private function writePlan(Store $store, array $rows, bool $restore, bool $strict): array
    {
        $changed = [];
        $storeId = (int) $store->getId();
        foreach ($rows as $row) {
            $type = $row['type'];
            $id = $row['id'];
            $sourceType = $type === 'home' ? 'cms' : $type;
            $scope = iterator_to_array($this->source->read($store, $sourceType, [$id], true, true), false);
            if ($scope === [] || !empty($scope[0]['shared']) !== $row['shared']) {
                throw new LocalizedException(__('The %1 #%2 is no longer eligible for this store view.', $type, $id));
            }

            $entity = $this->entities->load($type, $id, $storeId);
            if (
                $entity instanceof Page && ($this->paths->cmsType($entity, $storeId) !== $type
                || $this->source->cmsStoreIds($id, true) !== ($row['cms_assignments'] ?? []))
            ) {
                throw new LocalizedException(__('CMS page #%1 changed role or store assignments after preview.', $id));
            }
            $image = $entity instanceof Product ? $this->entities->image($entity) : null;
            if (isset($row['after']['alt']) && ($image['id'] ?? null) !== $row['image_id']) {
                throw new LocalizedException(__('The base image of product #%1 changed after preview.', $id));
            }
            $target = $this->checkChanges($entity, $storeId, $row, $image, $restore);
            if ($strict && count($target) !== count($row['after'])) {
                throw new LocalizedException(__('The catalog or rules changed. Preview the duplicate fixes again.'));
            }
            $gallery = $entity instanceof Product ? $this->checkGallery($entity, $storeId, $row['gallery'] ?? [], $restore) : [];
            if ($target === [] && $gallery === []) {
                continue;
            }
            if (isset($target['url_key'])) {
                $this->paths->assertAvailable($entity, (string) $target['url_key']['value'], $storeId);
            }
            if ($strict && $entity instanceof Page) {
                foreach ($target as $field => $state) {
                    $column = ['title' => 'meta_title', 'description' => 'meta_description', 'h1' => 'heading'][$field];
                    $expected = $restore ? $row['after'][$field] : $row['before'][$field]['value'];
                    if ($scope[0][$column] !== $expected) {
                        throw new LocalizedException(__('The catalog or rules changed. Preview the duplicate fixes again.'));
                    }
                }
            }
            if ($strict && !($entity instanceof Page)) {
                $expected = $restore
                    ? array_map(static fn (string $value) => ['value' => $value, 'local' => true], $row['after'])
                    : $row['before'];
                $this->metadata->repairCatalog(
                    $type,
                    $id,
                    $storeId,
                    $this->repairCodes($type, $target),
                    $this->repairCodes($type, $expected)
                );
            } elseif ($target !== []) {
                $this->entities->write($entity, $type, $store, $target, $image);
            }
            foreach ($gallery as $change) {
                $this->entities->writeGalleryLabel($entity, $change['id'], $storeId, $change['state']);
            }
            $saved = $this->entities->load($type, $id, $storeId);
            $savedImage = $saved instanceof Product ? $this->entities->image($saved) : null;
            foreach ($target as $field => $desired) {
                if ($this->entities->snapshot($saved, $type, $field, $storeId, $savedImage) !== $desired) {
                    throw new LocalizedException(__('Magento could not save the reviewed %1 for %2 #%3.', $field, $type, $id));
                }
            }
            foreach ($gallery as $change) {
                if ($this->entities->gallerySnapshot($saved, $change['id'], $change['file'], $storeId, true) !== $change['state']) {
                    throw new LocalizedException(__('Magento could not save the reviewed gallery label for product #%1.', $id));
                }
            }
            $changed[] = $row;
        }

        return $changed;
    }

    private function checkGallery(Product $product, int $storeId, array $plan, bool $restore): array
    {
        if ($plan === []) {
            return [];
        }

        $target = [];
        $images = $this->entities->gallery($product);
        usort($plan, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);
        foreach ($plan as $change) {
            $id = $change['id'];
            $file = $change['file'];
            $image = $images[$id] ?? null;
            if ($image === null || $image['file'] !== $file
                || (!$restore && ($image['position'] !== $change['position'] || $image['roles'] !== $change['roles']))
            ) {
                throw new LocalizedException(__('Gallery image %1 changed on product #%2 after preview.', $file, $product->getId()));
            }

            $current = $this->entities->gallerySnapshot($product, $id, $file, $storeId, true);
            $before = ['value' => $change['before']['value'], 'local' => $change['before']['local']];
            $after = ['value' => $change['after'], 'local' => true];
            $expected = $restore ? $after : $before;
            $desired = $restore ? $before : $after;
            if ($current === $desired) {
                continue;
            }
            if ($current !== $expected) {
                throw new LocalizedException(__('Gallery label for %1 changed on product #%2 after preview.', $file, $product->getId()));
            }
            $target[] = ['id' => $id, 'file' => $file, 'state' => $desired];
        }
        return $target;
    }

    private function checkChanges(
        Product|Category|Page $entity,
        int $storeId,
        array $row,
        ?array $image,
        bool $restore
    ): array {
        $target = [];
        foreach ($row['after'] as $field => $value) {
            if (!$restore && $field === 'url_key' && $this->fields->value($row['type'], $field, $value) !== $value) {
                throw new LocalizedException(__('The reviewed template plan contains an invalid URL key.'));
            }

            $before = $row['before'][$field];
            $after = ['value' => $value, 'local' => true];
            $expected = $restore ? $after : $before;
            $desired = $restore ? $before : $after;
            $current = $this->entities->snapshot($entity, $row['type'], $field, $storeId, $image);
            if ($current === $desired) {
                continue;
            }
            if ($current !== $expected) {
                throw new LocalizedException(
                    __('%1 changed on %2 #%3 after preview.', $field, $row['type'], $row['id'])
                );
            }
            $target[$field] = $desired;
        }

        return $target;
    }

    private function inStore(Store $store, callable $work): mixed
    {
        $previous = $this->stores->getStore()->getId();
        $this->stores->setCurrentStore($store->getId());
        try {
            return $this->state->emulateAreaCode(Area::AREA_ADMINHTML, $work);
        } finally {
            $this->stores->setCurrentStore($previous);
        }
    }

    private function refresh(array $rows): bool
    {
        $tags = [];
        foreach ($rows as $row) {
            $prefix = match ($row['type']) {
                'product' => Product::CACHE_TAG,
                'category' => Category::CACHE_TAG,
                'cms', 'home' => Page::CACHE_TAG,
            };
            $tags[] = $prefix . '_' . $row['id'];
        }

        try {
            $this->cache->clean($tags);
            $this->events->dispatch('clean_cache_by_tags', ['object' => new CacheTags($tags)]);
            return true;
        } catch (Throwable $exception) {
            $this->logger->error('Saved SEO template values, but cache refresh failed.', ['exception' => $exception]);
            return false;
        }
    }
}
