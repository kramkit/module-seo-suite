<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Link;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;

final class EntityPaths
{
    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly CategoryRepositoryInterface $categories,
        private readonly GetPageByIdentifierInterface $pages,
        private readonly PageRepositoryInterface $pageRepository,
        private readonly StoreManagerInterface $stores,
        private readonly UrlFinderInterface $rewrites,
        private readonly StorePath $paths,
        private readonly ?\KramKit\SeoSuite\Model\Url\CmsHierarchy $hierarchy = null,
        private readonly ?\KramKit\SeoSuite\Model\Url\Address $address = null
    ) {
    }

    /** @return array{path: string, name: string}|null */
    public function resolve(string $selector, int $storeId): ?array
    {
        if ($this->paths->isPublic($selector)) {
            return ['path' => $selector, 'name' => ''];
        }

        [$type, $value] = array_pad(explode(':', $selector, 2), 2, '');
        try {
            return match ($type) {
                'product' => $this->product($value, $storeId),
                'category' => $this->category((int) $value, $storeId),
                'cms' => $this->page($value, $storeId),
                default => null,
            };
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    public function selector(UrlRewrite $rewrite, int $storeId): ?string
    {
        if ((int) $rewrite->getRedirectType() !== 0) {
            return null;
        }

        try {
            $id = (int) $rewrite->getEntityId();
            return match ($rewrite->getEntityType()) {
                'product' => 'product:' . $this->products->getById($id, false, $storeId)->getSku(),
                'category' => 'category:' . $id,
                'cms-page' => 'cms:' . $this->pageRepository->getById($id)->getIdentifier(),
                default => null,
            };
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    /** @return array{path: string, name: string}|null */
    private function product(string $sku, int $storeId): ?array
    {
        $product = $this->products->get($sku, false, $storeId);
        $websiteId = (int) $this->stores->getStore($storeId)->getWebsiteId();
        if (
            (int) $product->getStatus() !== 1 || (int) $product->getVisibility() === 1
            || !in_array($websiteId, array_map('intval', $product->getWebsiteIds()), true)
        ) {
            return null;
        }

        return $this->byCanonicalRewrite(
            'product',
            'catalog/product/view/id/' . $product->getId(),
            (string) $product->getName(),
            $storeId
        );
    }

    /** @return array{path: string, name: string}|null */
    private function category(int $categoryId, int $storeId): ?array
    {
        if ($categoryId <= 0) {
            return null;
        }

        $category = $this->categories->get($categoryId, $storeId);
        $rootId = (int) $this->stores->getStore($storeId)->getRootCategoryId();
        $pathIds = array_map('intval', explode('/', (string) $category->getPath()));
        if (!(bool) $category->getIsActive() || $categoryId === $rootId || !in_array($rootId, $pathIds, true)) {
            return null;
        }

        return $this->byCanonicalRewrite(
            'category',
            'catalog/category/view/id/' . $categoryId,
            (string) $category->getName(),
            $storeId
        );
    }

    /** @return array{path: string, name: string}|null */
    private function page(string $identifier, int $storeId): ?array
    {
        $page = $this->pages->execute($identifier, $storeId);
        $path = '/' . ($this->hierarchy?->path((int) $page->getId(), (string) $page->getIdentifier(), $storeId)
            ?? $page->getIdentifier());
        $path = $this->address?->format($path, $storeId) ?? $path;
        return $page->isActive() && $this->paths->isPublic($path)
            ? ['path' => $path, 'name' => (string) $page->getTitle()]
            : null;
    }

    /** @return array{path: string, name: string}|null */
    private function byCanonicalRewrite(string $type, string $targetPath, string $name, int $storeId): ?array
    {
        $rewrite = $this->rewrites->findOneByData([
            'entity_type' => $type,
            'target_path' => $targetPath,
            'store_id' => $storeId,
            'redirect_type' => 0,
        ]);
        $path = '/' . ($rewrite !== null ? $rewrite->getRequestPath() : $targetPath);
        $path = $this->address?->format($path, $storeId) ?? $path;
        return $this->paths->isPublic($path) ? ['path' => $path, 'name' => $name] : null;
    }
}
