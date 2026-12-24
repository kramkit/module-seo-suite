<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Url;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Url\CategoryBreadcrumbs;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

final class BreadcrumbsTest extends TestCase
{
    public function testPathSelectionAndPriorityAndExcludedAncestor(): void
    {
        self::assertSame(['category10', 'product'], array_keys($this->trail('shortest', '')));
        self::assertSame(['category10', 'category11', 'product'], array_keys($this->trail('longest', '')));
        self::assertSame(['category10', 'category11', 'product'], array_keys($this->trail('shortest', "11 | 75\n21 | 100")));
    }

    private function trail(string $mode, string $priorities): array
    {
        $source = $this->createStub(ScopeConfigInterface::class);
        $source->method('isSetFlag')->willReturn(true);
        $source->method('getValue')->willReturnMap([
            ['kramkit_seo/urls/breadcrumb_mode', 'store', 4, $mode],
            ['kramkit_seo/urls/breadcrumb_priority', 'store', 4, $priorities],
        ]);
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(4);
        $store->method('getRootCategoryId')->willReturn(2);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $categories = [];
        foreach ([10 => '1/2/10', 11 => '1/2/10/11', 20 => '1/2/20', 21 => '1/2/20/21', 30 => '1/3/30'] as $id => $path) {
            $category = $this->createStub(Category::class);
            $category->method('getIsActive')->willReturn($id !== 20);
            $category->method('getPath')->willReturn($path);
            $category->method('getName')->willReturn('Category ' . $id);
            $category->method('getUrl')->willReturn('https://shop.test/category-' . $id);
            $categories[$id] = $category;
        }
        $repository = $this->createStub(CategoryRepositoryInterface::class);
        $repository->method('get')->willReturnCallback(static fn (int $id) => $categories[$id]);
        $product = $this->createStub(Product::class);
        $product->method('getCategoryIds')->willReturn([10, 11, 21, 30]);
        $product->method('getName')->willReturn('Product');
        return (new CategoryBreadcrumbs(new Config($source), $stores, $repository))->trail($product);
    }
}
