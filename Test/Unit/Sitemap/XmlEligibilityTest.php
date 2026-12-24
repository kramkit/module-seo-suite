<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Sitemap;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Policy;
use KramKit\SeoSuite\Model\Page\ProductConditions;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use KramKit\SeoSuite\Model\Sitemap\EntityExclusions;
use KramKit\SeoSuite\Model\Sitemap\Section;
use KramKit\SeoSuite\Model\Sitemap\XmlEligibility;
use KramKit\SeoSuite\Model\Url\Address;
use Magento\Catalog\Helper\Data as CatalogConfig;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as Categories;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\Collection as AttributeCollection;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as Attributes;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as Products;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as Pages;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use PHPUnit\Framework\TestCase;

final class XmlEligibilityTest extends TestCase
{
    public function testCatalogEvaluatesStoreScopedFieldsAndTypedRulesFromOneCollection(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(false);
        $scope->method('getValue')->willReturnCallback(static function (string $path, string $type, int $storeId): string {
            self::assertSame(3, $storeId);
            return match ($path) {
                'kramkit_seo/general/rules' => json_encode([
                    ['type' => 'product', 'sets' => [8], 'categories' => [17], 'robots' => 'NOINDEX,FOLLOW',
                        'conditions' => ['match' => 'all', 'terms' => [
                            ['field' => 'attribute', 'code' => 'color', 'op' => 'eq', 'value' => '14'],
                            ['field' => 'price', 'op' => 'gte', 'value' => '40.00'],
                        ]]],
                    ['type' => 'product', 'path' => '/rule.html', 'canonical' => '/replacement.html'],
                ], JSON_THROW_ON_ERROR),
                'kramkit_seo/indexing/patterns' => '{"/masked-*":"NOINDEX,FOLLOW"}',
                'design/search_engine_robots/default_robots' => 'INDEX,FOLLOW',
                default => '',
            };
        });

        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturn('https://shop.example/gb/');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $profiles = [
            1 => new DataObject(['id' => 1, 'attribute_set_id' => 8, 'category_ids' => [17], 'color' => '14']),
            2 => new DataObject([
                'id' => 2,
                'attribute_set_id' => 8,
                'category_ids' => [17],
                'color' => '14',
                'kramkit_seo_robots' => 'INDEX,FOLLOW',
            ]),
            3 => new DataObject(['id' => 3, 'kramkit_seo_canonical' => '/another.html']),
            4 => new DataObject(['id' => 4, 'kramkit_seo_canonical' => 'https://shop.example/gb/self.html']),
            5 => new DataObject(['id' => 5]),
            6 => new DataObject(['id' => 6]),
        ];
        $collection = $this->createMock(Collection::class);
        $collection->expects(self::once())->method('setStoreId')->with(3)->willReturnSelf();
        $collection->expects(self::once())->method('addAttributeToSelect')
            ->with(['kramkit_seo_robots', 'kramkit_seo_canonical', EntityExclusions::ATTRIBUTE, 'sku', 'color'])
            ->willReturnSelf();
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->expects(self::once())->method('load')->willReturnSelf();
        $collection->expects(self::once())->method('addCategoryIds')->willReturnSelf();
        $collection->method('getItems')->willReturn($profiles);

        $prices = $this->createMock(Collection::class);
        $prices->expects(self::once())->method('setStoreId')->with(3)->willReturnSelf();
        $prices->expects(self::once())->method('addAttributeToSelect')->with('price')->willReturnSelf();
        $prices->expects(self::once())->method('addFieldToFilter')->with('entity_id', ['in' => range(1, 6)])->willReturnSelf();
        $prices->method('getItems')->willReturn([
            new DataObject(['id' => 1, 'price' => '40.000000']),
            new DataObject(['id' => 2, 'price' => '60.000000']),
        ]);
        $products = $this->createMock(Products::class);
        $products->expects(self::exactly(2))->method('create')->willReturn($collection, $prices);
        $attributes = $this->createStub(Attributes::class);
        $attributeCollection = $this->createStub(AttributeCollection::class);
        $attributeCollection->method('getItems')->willReturn([(new \ReflectionClass(Attribute::class))
            ->newInstanceWithoutConstructor()->setData(['attribute_code' => 'color', 'frontend_input' => 'select'])]);
        $attributes->method('create')->willReturn($attributeCollection);
        $catalog = $this->createStub(CatalogConfig::class);
        $catalog->method('isPriceGlobal')->willReturn(false);
        $config = new Config($scope);
        $eligibility = new XmlEligibility(
            new Policy(new Config($scope), new Rules(new Text()), $scope),
            $this->createStub(Categories::class),
            $products,
            $this->createStub(Pages::class),
            $this->createStub(MetadataPool::class),
            $scope,
            $stores,
            $this->createStub(UrlFinderInterface::class),
            new Address($config, $stores),
            new ProductConditions($config, $attributes, $products, $catalog)
        );
        $paths = ['set.html', 'override.html', 'field.html', 'self.html', 'rule.html', 'masked-page.html'];
        $items = [];
        foreach ($paths as $index => $path) {
            $id = $index + 1;
            $items[$id] = new DataObject(['id' => $id, 'url' => $path]);
        }
        self::assertSame([2 => $items[2], 4 => $items[4]], $eligibility->catalog(Section::Products, $items, 3));
    }
}
