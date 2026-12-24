<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Generator;
use Magento\Catalog\Model\Category;
use Magento\CatalogUrlRewrite\Model\ProductUrlRewriteGenerator;
use Magento\CatalogUrlRewrite\Model\CategoryUrlRewriteGenerator;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Eav\Model\Entity\AbstractEntity;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use RuntimeException;

class Source
{
    private const BATCH_SIZE = 500;

    public function __construct(
        private readonly ProductResource $product,
        private readonly CategoryResource $category,
        private readonly PageResource $page,
        private readonly MetadataPool $metadataPool,
        private readonly StoreManagerInterface $stores
    ) {
    }

    /** @param list<int> $ids */
    public function read(
        StoreInterface $store,
        ?string $type = null,
        array $ids = [],
        bool $visibleOnly = true,
        bool $lock = false,
        int $after = 0,
        int $batchSize = self::BATCH_SIZE
    ): Generator {
        $storeId = (int) $store->getId();
        if ($type === null || $type === 'product') {
            $products = $this->catalogSelect($this->product, $storeId, ProductUrlRewriteGenerator::ENTITY_TYPE);
            $products->joinInner(
                ['website' => $this->product->getTable('catalog_product_website')],
                'website.product_id = e.entity_id',
                []
            )->where('website.website_id = ?', (int) $store->getWebsiteId());
            if ($visibleOnly) {
                $products
                    ->where(
                        $this->joinAttribute($products, $this->product, 'status', $storeId) . ' = ?',
                        Status::STATUS_ENABLED
                    )
                    ->where($this->joinAttribute($products, $this->product, 'visibility', $storeId) . ' IN (?)', [
                        Visibility::VISIBILITY_IN_CATALOG,
                        Visibility::VISIBILITY_IN_SEARCH,
                        Visibility::VISIBILITY_BOTH,
                    ]);
            }
            yield from $this->readPages($products, 'product', 'e.entity_id', $ids, $lock, $after, $batchSize);
        }

        if ($type === null || $type === 'category') {
            $rootId = (int) $this->stores->getGroup($store->getStoreGroupId())->getRootCategoryId();
            if ($rootId > Category::TREE_ROOT_ID) {
                $categories = $this->catalogSelect($this->category, $storeId, CategoryUrlRewriteGenerator::ENTITY_TYPE);
                $categories->columns('level')->where('e.path LIKE ?', Category::TREE_ROOT_ID . '/' . $rootId . '/%');
                if ($visibleOnly) {
                    $categories->where($this->joinAttribute($categories, $this->category, 'is_active', $storeId) . ' = ?', 1);
                }
                yield from $this->readPages($categories, 'category', 'e.entity_id', $ids, $lock, $after, $batchSize);
            }
        }

        if ($type === null || $type === 'cms') {
            $identifier = $this->metadataPool->getMetadata(PageInterface::class)->getIdentifierField();
            yield from $this->readPages($this->cmsSelect($storeId, $visibleOnly), 'cms', 'e.' . $identifier, $ids, $lock, $after, $batchSize);
        }
    }

    /** @param list<int> $ids */
    public function readDefaultCategories(array $ids = [], bool $lock = false): Generator
    {
        $categories = $this->catalogSelect(
            $this->category,
            Store::DEFAULT_STORE_ID,
            CategoryUrlRewriteGenerator::ENTITY_TYPE,
            false
        )->columns(['level', 'request_path' => new \Zend_Db_Expr('NULL')])
            ->where('e.level >= ?', 2);

        yield from $this->readPages($categories, 'category', 'e.entity_id', $ids, $lock);
    }

    private function catalogSelect(
        AbstractEntity $entity,
        int $storeId,
        string $type,
        bool $includeRewrite = true
    ): Select {
        $select = $entity->getConnection()->select()->from(['e' => $entity->getEntityTable()], ['entity_id']);

        foreach (['meta_title', 'meta_description', 'meta_keyword', 'name'] as $field) {
            $code = $field === 'meta_keyword' && $type === 'category' ? 'meta_keywords' : $field;
            $alias = $field === 'meta_keyword' ? 'meta_keywords' : $field;
            $select->columns([$alias => new \Zend_Db_Expr($this->joinAttribute($select, $entity, $code, $storeId))]);
        }

        if (!$includeRewrite) {
            return $select;
        }
        $heading = $this->joinAttribute($select, $entity, 'kramkit_seo_heading', $storeId);
        $select->columns(['heading' => new \Zend_Db_Expr($heading)]);

        $path = $select->getConnection()->select()
            ->from(['rewrite' => $entity->getTable('url_rewrite')], ['request_path'])
            ->where('rewrite.entity_type = ?', $type)
            ->where('rewrite.entity_id = e.entity_id')
            ->where('rewrite.store_id = ?', $storeId)
            ->where('rewrite.redirect_type = ?', 0)
            ->where('rewrite.metadata IS NULL')
            ->order('rewrite.is_autogenerated DESC')
            ->order('rewrite.url_rewrite_id ASC')
            ->limit(1);
        $select->columns(['request_path' => new \Zend_Db_Expr('(' . $path->assemble() . ')')]);

        return $select;
    }

    private function joinAttribute(Select $select, AbstractEntity $entity, string $code, int $storeId): string
    {
        $attribute = $entity->getAttribute($code);
        if (!$attribute || !$attribute->getId()) {
            throw new RuntimeException('Missing Magento audit attribute ' . $code);
        }
        if ($attribute->isStatic()) {
            return 'e.' . $code;
        }

        $connection = $select->getConnection();
        $link = $entity->getLinkField();
        $table = $attribute->getBackend()->getTable();
        $default = $code . '_default';
        $scoped = $code . '_store';
        $attributeId = (int) $attribute->getId();

        $select->joinLeft(
            [$default => $table],
            "$default.$link = e.$link AND $default.attribute_id = $attributeId AND $default.store_id = 0",
            []
        );
        if ($storeId === Store::DEFAULT_STORE_ID || $attribute->isScopeGlobal()) {
            return "$default.value";
        }

        $select->joinLeft(
            [$scoped => $table],
            "$scoped.$link = e.$link AND $scoped.attribute_id = $attributeId AND $scoped.store_id = $storeId",
            []
        );

        // A store row with an empty value overrides its default.
        return (string) $connection->getCheckSql("$scoped.value_id IS NOT NULL", "$scoped.value", "$default.value");
    }

    /** @return list<int> */
    public function cmsStoreIds(int $id, bool $lock = false): array
    {
        $metadata = $this->metadataPool->getMetadata(PageInterface::class);
        $link = $metadata->getLinkField();
        $identifier = $metadata->getIdentifierField();
        $connection = $this->page->getConnection();
        $query = $connection->select()
            ->from(['e' => $this->page->getMainTable()], [])
            ->joinInner(
                ['assignment' => $this->page->getTable('cms_page_store')],
                "assignment.$link = e.$link",
                ['store_id']
            )->where("e.$identifier = ?", $id)
            ->order('assignment.store_id ASC')
            ->forUpdate($lock);

        return array_map('intval', $connection->fetchCol($query));
    }

    private function cmsSelect(int $storeId, bool $visibleOnly): Select
    {
        $metadata = $this->metadataPool->getMetadata(PageInterface::class);
        $link = $metadata->getLinkField();
        $connection = $this->page->getConnection();
        $pageTable = $this->page->getMainTable();
        $storeTable = $this->page->getTable('cms_page_store');
        $select = $connection->select()->from(['e' => $pageTable], [
            'entity_id' => $metadata->getIdentifierField(),
            'meta_title',
            'meta_description',
            'meta_keywords',
            'name' => 'title',
            'heading' => 'content_heading',
            'request_path' => 'identifier',
        ]);

        // A page assigned to both scopes still produces just one audit row.
        $assigned = $connection->select()->from(['assignment' => $storeTable], [])
            ->where('assignment.store_id IN (?)', [Store::DEFAULT_STORE_ID, $storeId]);
        $select->exists($assigned, "assignment.$link = e.$link");

        $otherAssignment = $connection->select()->from(['assignment' => $storeTable], [new \Zend_Db_Expr('1')])
            ->where('assignment.store_id <> ?', $storeId)
            ->where("assignment.$link = e.$link");
        $select->columns(['shared' => new \Zend_Db_Expr('EXISTS (' . $otherAssignment->assemble() . ')')]);
        if (!$visibleOnly) {
            return $select;
        }
        $select->where('e.is_active = ?', 1);

        // Magento's identifier lookup gives the active store assignment priority over All Store Views.
        $override = $connection->select()->from(['override_page' => $pageTable], [])
            ->joinInner(
                ['override_store' => $storeTable],
                "override_store.$link = override_page.$link",
                []
            )
            ->where('override_store.store_id = ?', $storeId)
            ->where('override_page.is_active = ?', 1)
            ->where('override_page.identifier = e.identifier')
            ->where("override_page.$link <> e.$link");

        return $select->exists($override, '1 = 1', false);
    }

    /** @param list<int> $ids */
    private function readPages(
        Select $select,
        string $type,
        string $idColumn,
        array $ids,
        bool $lock,
        int $after = 0,
        int $batchSize = self::BATCH_SIZE
    ): Generator {
        $connection = $select->getConnection();
        $cursor = $after;
        $batchSize = max(1, min($batchSize, self::BATCH_SIZE));
        $select->order($idColumn . ' ASC')->limit($batchSize)->forUpdate($lock);
        if ($ids !== []) {
            $select->where($idColumn . ' IN (?)', $ids);
        }

        do {
            $batch = clone $select;
            $batch->where($idColumn . ' > ?', $cursor);
            $rows = $connection->fetchAll($batch);

            foreach ($rows as $row) {
                $row['entity_id'] = $cursor = (int) $row['entity_id'];
                $row['entity_type'] = $type;
                // An absent catalog heading inherits the name. Only audit explicit overrides here.
                if ($type !== 'cms' && trim((string) ($row['heading'] ?? '')) === '') {
                    unset($row['heading']);
                }
                yield $row;
            }
        } while (count($rows) === $batchSize);
    }
}
