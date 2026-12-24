<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Model\Page;
use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Eav\Model\Entity\AbstractEntity;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Indexer\IndexerRegistry;
use Psr\Log\LoggerInterface;
use Throwable;

class WriteMetadata
{
    public function __construct(
        private readonly ProductResource $product,
        private readonly CategoryResource $category,
        private readonly PageResource $page,
        private readonly MetadataPool $metadata,
        private readonly CacheInterface $cache,
        private readonly ManagerInterface $events,
        private readonly IndexerRegistry $indexers,
        private readonly LoggerInterface $logger
    ) {
    }

    public function transaction(callable $write): void
    {
        $connection = $this->product->getConnection();
        if ($connection !== $this->category->getConnection() || $connection !== $this->page->getConnection()) {
            throw new LocalizedException(__('Bulk metadata editing requires a shared catalog and CMS database.'));
        }
        $connection->beginTransaction();
        try {
            $write();
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
    }

    public function write(string $type, int $id, int $storeId, array $fields): void
    {
        $fields = array_intersect_key($fields, Editor::FIELDS);
        if ($storeId === 0 && $type !== 'category') {
            throw new LocalizedException(__('Default scope editing is available only for categories.'));
        }
        if ($fields === [] || $id < 1 || $storeId < 0 || !in_array($type, Report::TYPES, true)) {
            throw new LocalizedException(__('No editable metadata values were supplied.'));
        }

        if ($type === 'cms') {
            $identifier = $this->metadata->getMetadata(PageInterface::class)->getIdentifierField();
            $this->page->getConnection()->update($this->page->getMainTable(), $fields, ["$identifier = ?" => $id]);
            return;
        }

        $entity = $type === 'product' ? $this->product : $this->category;
        $this->writeCatalog($entity, $id, $storeId, $fields);
    }

    /** Change only reviewed EAV rows. A full entity save can materialize unrelated inherited values. */
    public function repairCatalog(string $type, int $id, int $storeId, array $target, array $expected): void
    {
        if ($storeId < 1 || !in_array($type, ['product', 'category'], true)
            || !$target || array_diff(array_keys($target), ['meta_title', 'meta_description', 'kramkit_seo_heading'])) {
            throw new LocalizedException(__('No editable metadata values were supplied.'));
        }
        $this->writeCatalog(
            $type === 'product' ? $this->product : $this->category,
            $id,
            $storeId,
            array_map(static fn (array $state) => $state['value'], $target),
            $target,
            $expected
        );
    }

    private function writeCatalog(
        AbstractEntity $resource,
        int $id,
        int $storeId,
        array $fields,
        array $target = [],
        array $expected = []
    ): void {
        $connection = $resource->getConnection();
        $link = $resource->getLinkField();
        $identifier = $resource->getEntityIdField();
        $entityTable = $resource->getEntityTable();
        $key = $connection->fetchOne(
            $connection->select()->from($entityTable, $link)->where("$identifier = ?", $id)
        );
        if ($key === false) {
            throw new LocalizedException(__('This item no longer exists.'));
        }

        foreach ($fields as $field => $value) {
            $code = $field === 'meta_keywords' && $resource === $this->product ? 'meta_keyword' : $field;
            $attribute = $resource->getAttribute($code);
            if (
                !$attribute || !$attribute->getId() || !$attribute->isScopeStore()
                || !in_array($attribute->getBackendType(), ['varchar', 'text'], true)
            ) {
                throw new LocalizedException(__('The %1 attribute cannot be edited for one store view.', $field));
            }
            if ($target) {
                $table = $attribute->getBackend()->getTable();
                $current = $connection->fetchPairs($connection->select()->from($table, ['store_id', 'value'])
                    ->where("$link = ?", $key)->where('attribute_id = ?', $attribute->getId())
                    ->where('store_id IN (?)', [0, $storeId])->forUpdate());
                $local = array_key_exists($storeId, $current);
                $state = ['value' => $local ? $current[$storeId] : ($current[0] ?? null), 'local' => $local];
                if ($state !== ($expected[$field] ?? null)
                    || (!$target[$field]['local'] && ($current[0] ?? null) !== $value)) {
                    throw new LocalizedException(__('The catalog or rules changed. Preview the duplicate fixes again.'));
                }
                if (!$target[$field]['local']) {
                    $connection->delete($table, [
                        "$link = ?" => $key, 'attribute_id = ?' => $attribute->getId(), 'store_id = ?' => $storeId,
                    ]);
                    continue;
                }
            }
            if ($attribute->getBackendType() === 'varchar' && mb_strlen((string) $value, 'UTF-8') > 255) {
                throw new LocalizedException(__('The %1 attribute supports up to 255 characters.', $field));
            }

            $connection->insertOnDuplicate($attribute->getBackend()->getTable(), [
                $link => (int) $key,
                'attribute_id' => (int) $attribute->getId(),
                'store_id' => $storeId,
                'value' => $value,
            ], ['value']);
        }

        $connection->update($entityTable, ['updated_at' => gmdate('Y-m-d H:i:s')], ["$identifier = ?" => $id]);
    }

    public function refresh(array $changes): bool
    {
        $tags = [];
        $searchIds = [];
        foreach ($changes as $change) {
            $type = $change['entity_type'];
            $id = $change['entity_id'];
            $prefix = match ($type) {
                'product' => Product::CACHE_TAG,
                'category' => Category::CACHE_TAG,
                'cms' => Page::CACHE_TAG,
            };
            $tags[] = $prefix . '_' . $id;

            if ($type === 'product') {
                foreach (array_keys($change['after']) as $field) {
                    $code = $field === 'meta_keywords' ? 'meta_keyword' : $field;
                    if ($this->product->getAttribute($code)->getIsSearchable()) {
                        $searchIds[] = $id;
                        break;
                    }
                }
            }
        }

        try {
            $this->cache->clean($tags);
            $this->events->dispatch('clean_cache_by_tags', ['object' => new CacheTags($tags)]);
            if ($searchIds !== []) {
                $indexer = $this->indexers->get('catalogsearch_fulltext');
                if (!$indexer->isScheduled()) {
                    $indexer->reindexList($searchIds);
                }
            }
            return true;
        } catch (Throwable $exception) {
            $this->logger->error('Saved SEO metadata, but could not refresh caches or search.', ['exception' => $exception]);
            return false;
        }
    }
}
