<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Page;
use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;
use Throwable;

class Entities
{
    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly CategoryFactory $categoryFactory,
        private readonly CategoryRepositoryInterface $categories,
        private readonly PageRepositoryInterface $pages,
        private readonly ProductResource $product,
        private readonly CategoryResource $category,
        private readonly PageResource $page,
        private readonly Fields $fields
    ) {
    }

    public function load(string $type, int $id, int $storeId): Product|Category|Page
    {
        return match ($type) {
            'product' => $this->products->getById($id, true, $storeId, true),
            'category' => $this->loadCategory($id, $storeId),
            'cms', 'home' => $this->pages->getById($id),
        };
    }

    private function loadCategory(int $id, int $storeId): Category
    {
        $model = $this->categoryFactory->create()->setStoreId($storeId);
        $this->category->load($model, $id);
        if (!$model->getId()) {
            throw new LocalizedException(__('Category #%1 no longer exists.', $id));
        }
        return $model;
    }

    /**
     * Resolve only the Magento gallery entry attached to the primary image in this store view.
     *
     * @return array{id: int, label: ?string}|null
     */
    public function image(Product $product): ?array
    {
        $base = $product->getImage();
        if (!$base || $base === 'no_selection') {
            return null;
        }

        foreach ($product->getMediaGallery('images') ?? [] as $entry) {
            if (($entry['file'] ?? null) === $base && !empty($entry['value_id'])) {
                return ['id' => (int) $entry['value_id'], 'label' => $entry['label'] ?? null];
            }
        }
        return null;
    }

    /** @return array<int, array{file: string, label: string, position: int, roles: list<string>}> */
    public function gallery(Product $product): array
    {
        $roles = [
            'image' => $product->getData('image'),
            'small_image' => $product->getData('small_image'),
            'thumbnail' => $product->getData('thumbnail'),
            'swatch_image' => $product->getData('swatch_image'),
        ];
        $images = [];
        foreach ($product->getMediaGallery('images') ?? [] as $entry) {
            $id = (int) ($entry['value_id'] ?? 0);
            $file = $entry['file'] ?? '';
            if ($id <= 0 || !is_string($file) || $file === '' || !empty($entry['removed'])) {
                continue;
            }
            $images[$id] = [
                'file' => $file,
                'label' => (string) ($entry['label'] ?? ''),
                'position' => (int) ($entry['position'] ?? 0),
                'roles' => array_keys(array_filter($roles, static fn (mixed $role): bool => $role === $file)),
            ];
        }
        return $images;
    }

    /** @return array{value: ?string, local: bool}|null */
    public function gallerySnapshot(
        Product $product,
        int $imageId,
        string $file,
        int $storeId,
        bool $lock = false
    ): ?array {
        $db = $this->product->getConnection();
        $link = $this->product->getLinkField();
        $entity = (int) $product->getData($link);
        $path = $db->fetchOne($db->select()->from(
            ['association' => $this->product->getTable(Gallery::GALLERY_VALUE_TO_ENTITY_TABLE)],
            []
        )->joinInner(
            ['gallery' => $this->product->getTable(Gallery::GALLERY_TABLE)],
            'gallery.value_id = association.value_id',
            ['value']
        )->where('association.' . $link . ' = ?', $entity)->where('association.value_id = ?', $imageId)->forUpdate($lock));
        if ($path !== $file) {
            return null;
        }

        $rows = $db->fetchAll($db->select()->from(
            $this->product->getTable(Gallery::GALLERY_VALUE_TABLE),
            ['store_id', 'label']
        )->where($link . ' = ?', $entity)->where('value_id = ?', $imageId)
            ->where('store_id IN (?)', [0, $storeId])->forUpdate($lock));

        $labels = [];
        foreach ($rows as $row) {
            $scope = (int) $row['store_id'];
            if (array_key_exists($scope, $labels)) {
                throw new LocalizedException(__('The product image has conflicting store-specific gallery rows.'));
            }
            $labels[$scope] = $row['label'];
        }

        return ['value' => $labels[$storeId] ?? $labels[0] ?? null, 'local' => isset($labels[$storeId])];
    }

    /** @param array{value: ?string, local: bool} $state */
    public function writeGalleryLabel(Product $product, int $imageId, int $storeId, array $state): void
    {
        $this->writeImage($product, $imageId, $storeId, $state['local'] ? $state['value'] : null);
    }

    public function snapshot(
        Product|Category|Page $entity,
        string $type,
        string $field,
        int $storeId,
        ?array $image
    ): ?array {
        $code = $this->fields->code($type, $field);
        if ($code === null) {
            return null;
        }
        if ($entity instanceof Page) {
            return ['value' => $this->fields->raw($entity, $type, $field), 'local' => true];
        }
        $resource = $entity instanceof Product ? $this->product : $this->category;
        $db = $resource->getConnection();
        if ($field === 'alt') {
            if ($image === null) {
                return null;
            }
            $row = $db->fetchRow($db->select()->from($resource->getTable(Gallery::GALLERY_VALUE_TABLE), ['label'])
                ->where('value_id = ?', $image['id'])
                ->where($resource->getLinkField() . ' = ?', (int) $entity->getData($resource->getLinkField()))
                ->where('store_id = ?', $storeId)
                ->limit(1));

            return ['value' => $image['label'], 'local' => $row !== false && $row['label'] !== null];
        }

        $attribute = $resource->getAttribute($code);
        if (!$attribute || !$attribute->getId() || !$attribute->isScopeStore() || $attribute->isStatic()) {
            return null;
        }

        $link = $resource->getLinkField();
        $row = $db->fetchRow($db->select()->from($attribute->getBackend()->getTable(), ['value'])
            ->where($link . ' = ?', (int) $entity->getData($link))
            ->where('attribute_id = ?', (int) $attribute->getId())
            ->where('store_id = ?', $storeId));

        return ['value' => $this->fields->raw($entity, $type, $field), 'local' => $row !== false];
    }

    /** Native entity saves run inside one transaction with any repairs to EAV inheritance. */
    public function transaction(callable $work): mixed
    {
        $connection = $this->product->getConnection();
        if ($connection !== $this->category->getConnection() || $connection !== $this->page->getConnection()) {
            throw new LocalizedException(__('SEO template writes require a shared catalog and CMS database.'));
        }

        $this->product->beginTransaction();
        try {
            $result = $work();
            $this->product->commit();
            return $result;
        } catch (Throwable $exception) {
            $this->product->rollBack();
            throw $exception;
        }
    }

    public function write(
        Product|Category|Page $entity,
        string $type,
        Store $store,
        array $target,
        ?array $image
    ): void {
        $storeId = (int) $store->getId();
        foreach ($target as $field => $state) {
            if ($field !== 'alt') {
                $entity->setData($this->fields->code($type, $field), $state['value']);
            }
        }

        if ($entity instanceof Page) {
            $this->pages->save($entity);
            return;
        }

        $entity->setStoreId($storeId);
        if (isset($target['url_key'])) {
            $entity->setData('save_rewrites_history', true);
            if ($entity instanceof Product) {
                $entity->unsetData('url_path');
            }
        }

        if ($entity instanceof Product) {
            $this->products->save($entity);
        } else {
            $this->categories->save($entity);
        }

        foreach ($target as $field => $state) {
            if ($field === 'alt') {
                $this->writeImage($entity, $image['id'], $storeId, $state['local'] ? $state['value'] : null);
            } elseif (!$state['local']) {
                $this->restoreInheritance($entity, $type, $field, $storeId);
            }
        }
    }

    private function restoreInheritance(
        Product|Category $entity,
        string $type,
        string $field,
        int $storeId
    ): void {
        $resource = $entity instanceof Product ? $this->product : $this->category;
        $attribute = $resource->getAttribute($this->fields->code($type, $field));
        $link = $resource->getLinkField();
        $resource->getConnection()->delete($attribute->getBackend()->getTable(), [
            "$link = ?" => (int) $entity->getData($link),
            'attribute_id = ?' => (int) $attribute->getId(),
            'store_id = ?' => $storeId,
        ]);
    }

    private function writeImage(Product $product, int $imageId, int $storeId, ?string $value): void
    {
        $db = $this->product->getConnection();
        $table = $this->product->getTable(Gallery::GALLERY_VALUE_TABLE);
        $link = $this->product->getLinkField();
        $scope = ['value_id' => $imageId, 'store_id' => $storeId, $link => (int) $product->getData($link)];
        $query = $db->select()->from($table, ['record_id'])->forUpdate();
        foreach ($scope as $column => $id) {
            $query->where($column . ' = ?', $id);
        }

        $record = $db->fetchCol($query);
        if (count($record) > 1) {
            throw new LocalizedException(__('The product image has conflicting store-specific gallery rows.'));
        }
        if ($record !== []) {
            $db->update($table, ['label' => $value], ['record_id = ?' => (int) $record[0]]);
        } elseif ($value !== null) {
            // Preserve inheritance of the other gallery settings.
            $db->insert($table, $scope + ['label' => $value, 'position' => null, 'disabled' => null]);
        }
    }
}
