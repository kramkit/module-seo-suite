<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Markup;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\EntityData;
use KramKit\SeoSuite\Model\Page\Markup;
use KramKit\SeoSuite\Model\Page\Markup\Analytics;
use KramKit\SeoSuite\Model\Page\Markup\Breadcrumbs;
use KramKit\SeoSuite\Model\Page\Markup\Business;
use KramKit\SeoSuite\Model\Page\Markup\Microdata;
use KramKit\SeoSuite\Model\Page\Markup\Offer;
use KramKit\SeoSuite\Model\Page\Markup\Options;
use KramKit\SeoSuite\Model\Page\Markup\Pictures;
use KramKit\SeoSuite\Model\Page\Markup\Social;
use KramKit\SeoSuite\Model\Page\ProductConditions;
use KramKit\SeoSuite\Model\Page\ProductGraph;
use Magento\Catalog\Helper\Data;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Media\Config as Media;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as Attributes;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as Products;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Eav\Model\Entity\Attribute\Source\SourceInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\Price\PriceInterface;
use Magento\Framework\Pricing\PriceInfoInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Page\Config as Head;
use Magento\Framework\View\Page\Title;
use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\InventorySalesApi\Api\IsProductSalableInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Review\Model\ResourceModel\Review\CollectionFactory;
use Magento\Review\Model\ReviewFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\Website;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Magento generates these factories during DI compilation. Isolated tests may run before that.
class ReviewFactoryFixture
{
    public function create(array $data = []): object
    {
        throw new \LogicException('Configure a factory double for tests using reviews.');
    }
}

foreach ([ReviewFactory::class, CollectionFactory::class] as $factory) {
    if (!class_exists($factory)) {
        class_alias(ReviewFactoryFixture::class, $factory);
    }
}

final class MarkupTest extends TestCase
{
    public function testWebsiteLocalBusinessDatesFaqAndBreadcrumbs(): void
    {
        [$markup, $store] = $this->services(
            ['markup/website', 'markup/pages', 'markup_advanced/entity_dates', 'markup_advanced/breadcrumbs'],
            [
                'markup_advanced/site' => '{"name":"Site","search":true}',
                'markup_advanced/seller' => '{"type":"LocalBusiness","enabled":true,"name":"Store","country":"GB","location":"London","opening_hours":["Mo-Fr 09:00-17:00"]}',
                'markup/faq' => '{"/about":{"Legacy?":"Old"}}',
            ]
        );
        $page = new DataObject(['title' => 'About', 'creation_time' => '2022-01-15 04:00:00', 'update_time' => '2024-06-20 00:00:00']);
        $context = [
            'type' => 'cms', 'path' => '/about', 'base' => 'https://shop.test/gb/',
            'faq' => [['question' => 'Shipping?', 'answer' => '<p>Within <b>United Kingdom</b>.</p>']],
            'breadcrumbs' => [
                ['name' => 'Store', 'url' => 'https://shop.test/gb/'],
                ['name' => 'About', 'url' => 'https://shop.test/gb/about'],
            ],
        ];
        $graph = $markup->graph($page, $store, $context, 'https://shop.test/gb/about');
        $nodes = array_column($graph, null, '@type');
        self::assertSame('GB', $nodes['LocalBusiness']['address']['addressCountry']);
        self::assertSame('https://shop.test/gb/#organization', $nodes['WebSite']['publisher']['@id']);
        self::assertStringEndsWith('/catalogsearch/result/?q={search_term_string}', $nodes['WebSite']['potentialAction']['target']['urlTemplate']);
        self::assertSame('2022-01-15', $nodes['WebPage']['dateCreated']);
        self::assertSame('2024-06-20', $nodes['WebPage']['dateModified']);
        self::assertSame([1, 2], array_column($nodes['BreadcrumbList']['itemListElement'], 'position'));
        self::assertSame('Within United Kingdom.', $nodes['FAQPage']['mainEntity'][0]['acceptedAnswer']['text']);

        $context['faq'] = [];
        self::assertNotContains('FAQPage', array_column($markup->graph($page, $store, $context, 'https://shop.test/gb/about'), '@type'));
    }

    public function testNoindexListingSuppressionAndPageSpecificCards(): void
    {
        [$markup, $store] = $this->services(
            ['markup/pages'],
            [
                'markup_advanced/open_graph' => '{"category":{"enabled":true,"title_attribute":"name","description_limit":8}}',
                'markup_advanced/x_cards' => '{"category":{"enabled":true},"handle":"@kramkit"}',
                'markup_advanced/site' => '{"fb_app_id":"1234","image":"https://shop.test/image.png"}',
                'markup_advanced/analytics' => '{"enabled":true,"category":{"enabled":true,"selector":".category-description","action":"click"}}',
            ]
        );
        $title = $this->createStub(Title::class);
        $title->method('get')->willReturn('Default title');
        $head = $this->createMock(Head::class);
        $head->method('getTitle')->willReturn($title);
        $head->method('getDescription')->willReturn('Long description');
        $head->method('getRobots')->willReturn('NOINDEX,FOLLOW');
        $metadata = [];
        $head->expects(self::atLeastOnce())->method('setMetadata')->willReturnCallback(static function (string $key, string $value) use (&$metadata): void {
            $metadata[$key] = $value;
        });
        $data = $markup->prepare(
            $head,
            new DataObject(['name' => 'Shoes & Boots']),
            $store,
            ['type' => 'category', 'id' => 8, 'path' => '/shoes', 'base' => 'https://shop.test/gb/'],
            'https://shop.test/gb/shoes'
        );
        self::assertSame([], $data['json']);
        self::assertSame('Shoes & Boots', $metadata['og:title']);
        self::assertSame('Long des', $metadata['og:description']);
        self::assertSame('@kramkit', $metadata['twitter:site']);
        self::assertSame('1234', $data['facebook_app_id']);
        self::assertSame('category-8', $data['analytics']['id']);
        $api = $markup->headless(
            new DataObject(['name' => 'Shoes & Boots']),
            $store,
            ['type' => 'category', 'title' => 'Default title', 'description' => 'Long description', 'robots' => 'NOINDEX,FOLLOW'],
            'https://shop.test/gb/shoes'
        );
        self::assertEquals($metadata + ['fb:app_id' => '1234'], $api['social']);
        self::assertSame([], $api['json']);
    }

    public function testOfferUsesSelectedCurrencyAvailabilityAndPolicy(): void
    {
        [$markup, $store] = $this->services(
            ['markup/product', 'markup/gallery'],
            [
                'markup_advanced/product' => '{"condition_default":"refurbished","price_until":"2027-01-05"}',
                'markup_advanced/shipping' => '{"enabled":true,"countries":["GB"],"cost":5,"handling_min":1,"handling_max":2,"transit_min":2,"transit_max":4,"business_days":["Monday","Tuesday"]}',
                'markup_advanced/returns' => '{"enabled":true,"countries":["GB"],"policy":"finite","days":14,"methods":["mail"],"fees":"free"}',
            ]
        );
        $amount = $this->createStub(AmountInterface::class);
        $amount->method('getValue')->willReturn(24.5);
        $price = $this->createStub(PriceInterface::class);
        $price->method('getAmount')->willReturn($amount);
        $prices = $this->createStub(PriceInfoInterface::class);
        $prices->method('getPrice')->willReturn($price);

        $product = $this->getMockBuilder(Product::class)->disableOriginalConstructor()->onlyMethods(
            ['getTypeId', 'getName', 'getPriceInfo', 'getMediaGalleryImages']
        )->getMock();
        $product->method('getTypeId')->willReturn('simple');
        $product->method('getName')->willReturn('Boots');
        $product->method('getPriceInfo')->willReturn($prices);
        $product->expects(self::exactly(2))->method('getMediaGalleryImages')->willReturn([
            new DataObject(['file' => '/main.jpg']),
            new DataObject(['file' => '/second.jpg']),
            new DataObject(['file' => '/hidden.jpg', 'disabled' => true]),
        ]);
        $product->setData('sku', 'B-123')->setData('image', '/main.jpg');

        $graph = $markup->graph($product, $store, ['type' => 'product', 'base' => 'https://shop.test/gb/'], 'https://shop.test/gb/boots');
        self::assertSame('Product', $graph[0]['@type']);
        self::assertSame(['https://shop.test/media/main.jpg', 'https://shop.test/media/second.jpg'], $graph[0]['image']);
        $offer = $graph[0]['offers'];
        self::assertSame(24.5, $offer['price']);
        self::assertSame('GBP', $offer['priceCurrency']);
        self::assertSame('https://schema.org/InStock', $offer['availability']);
        self::assertSame('https://schema.org/RefurbishedCondition', $offer['itemCondition']);
        self::assertSame('2027-01-05', $offer['priceValidUntil']);
        self::assertSame('GB', $offer['shippingDetails']['shippingDestination']['addressCountry']);
        self::assertSame(4, $offer['shippingDetails']['deliveryTime']['transitTime']['maxValue']);
        self::assertSame(14, $offer['hasMerchantReturnPolicy']['merchantReturnDays']);

        $product->setData('can_show_price', false);
        self::assertArrayNotHasKey('offers', $markup->graph($product, $store, ['type' => 'product'], 'https://shop.test/gb/boots')[0]);
    }

    public function testConfigurableGroupUsesActualChildPricesAndOptionSelection(): void
    {
        [$markup, $store] = $this->services(
            ['markup/product', 'markup/variants'],
            ['markup_advanced/product' => '{"variant_mapping":{"color":"color"}}']
        );
        $source = $this->createStub(SourceInterface::class);
        $source->method('getOptionText')->willReturnMap([[15, 'Blue'], [24, 'Red']]);
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getId')->willReturn(123);
        $attribute->method('getAttributeCode')->willReturn('color');
        $attribute->method('getSource')->willReturn($source);
        $axis = new DataObject(['product_attribute' => $attribute]);

        $children = [];
        foreach ([15 => 25, 24 => 40] as $option => $priceValue) {
            $amount = $this->createStub(AmountInterface::class);
            $amount->method('getValue')->willReturn($priceValue);
            $price = $this->createStub(PriceInterface::class);
            $price->method('getAmount')->willReturn($amount);
            $prices = $this->createStub(PriceInfoInterface::class);
            $prices->method('getPrice')->willReturn($price);
            $child = $this->getMockBuilder(Product::class)->disableOriginalConstructor()->onlyMethods(
                ['getTypeId', 'getName', 'getPriceInfo', 'getStatus']
            )->getMock();
            $child->expects(self::once())->method('getPriceInfo')->willReturn($prices);
            $child->method('getStatus')->willReturn(1);
            $child->method('getTypeId')->willReturn('simple');
            $child->method('getName')->willReturn('Boots');
            $child->setData('sku', 'B-' . $option)->setData('color', $option);
            $children[] = $child;
        }
        $configurable = $this->createStub(Configurable::class);
        $configurable->method('getConfigurableAttributes')->willReturn([$axis]);
        $configurable->method('getUsedProducts')->willReturn($children);
        $parent = $this->getMockBuilder(Product::class)->disableOriginalConstructor()->onlyMethods(
            ['getTypeId', 'getName', 'getTypeInstance']
        )->getMock();
        $parent->expects(self::once())->method('getTypeInstance')->willReturn($configurable);
        $parent->method('getTypeId')->willReturn('configurable');
        $parent->method('getName')->willReturn('Boots');
        $parent->setData('sku', 'B-CONFIG');

        $graph = $markup->graph($parent, $store, ['type' => 'product'], 'https://shop.test/gb/boots');
        self::assertSame('ProductGroup', $graph[0]['@type']);
        self::assertSame(['https://schema.org/color'], $graph[0]['variesBy']);
        self::assertSame(['Blue', 'Red'], array_column($graph[0]['hasVariant'], 'color'));
        self::assertSame([25, 40], array_column(array_column($graph[0]['hasVariant'], 'offers'), 'price'));
        self::assertSame(['https://shop.test/gb/boots#123=15', 'https://shop.test/gb/boots#123=24'], array_column($graph[0]['hasVariant'], 'url'));
        self::assertArrayNotHasKey('offers', $graph[0]);
    }

    #[DataProvider('invalidProfiles')]
    public function testRejectsInvalidProfiles(string $group, string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Options::parse($group, $value);
    }

    public static function invalidProfiles(): iterable
    {
        yield ['site', '["a"]'];
        yield ['seller', '{"email":"invalid"}'];
        yield ['open_graph', '{"product":{"description_limit":"5"}}'];
        yield ['product', '{"measurements":{"height":{"attribute":"height"}}}'];
        yield ['shipping', '{"enabled":true,"countries":["GB"],"cost":10,"max_cost":5}'];
        yield ['returns', '{"enabled":true,"countries":["GB"],"policy":"finite"}'];
        yield ['analytics', '{"enabled":true,"cms":{"action":"unapproved"}}'];
    }

    public function testNativeMarkupSuppressionWaitsForMatchingGraphAndPreservesHtml(): void
    {
        $policy = new Microdata();
        $body = 'class="product-page" itemscope="" itemtype="https://schema.org/Product" itemid="https://shop.test/p#product"';
        $html = '<div class="rating" itemprop="aggregateRating" itemscope itemtype="https://schema.org/AggregateRating">'
            . '<span title="saved itemprop text" itemprop="ratingValue">4.5</span></div>';
        self::assertSame($body, $policy->body($body));
        $policy->activate(7, true, true);
        self::assertSame('class="product-page"', $policy->body($body));
        self::assertSame($html, $policy->reviews(8, $html));
        self::assertSame('<div class="rating"><span title="saved itemprop text">4.5</span></div>', $policy->reviews(7, $html));
        $policy->_resetState();
        self::assertSame($html, $policy->reviews(7, $html));
    }

    /** @return array{Markup, Store} */
    private function services(array $enabled, array $values): array
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(static fn (string $path): bool =>
            $path === 'kramkit_seo/general/enabled' || in_array(substr($path, strlen(Config::PREFIX)), $enabled, true));
        $scope->method('getValue')->willReturnCallback(static fn (string $path): string =>
            $values[substr($path, strlen(Config::PREFIX))] ?? '');
        $config = new Config($scope);
        $options = new Options($config);
        $media = $this->createStub(Media::class);
        $media->method('getMediaUrl')->willReturnCallback(static fn (string $file): string => 'https://shop.test/media' . $file);
        $pictures = new Pictures($media);
        $attributes = new EntityData($config, new ProductConditions(
            $config, $this->createStub(Attributes::class), $this->createStub(Products::class), $this->createStub(Data::class)
        ));
        $stock = $this->createStub(StockInterface::class);
        $stock->method('getStockId')->willReturn(1);
        $stockResolver = $this->createStub(StockResolverInterface::class);
        $stockResolver->method('execute')->willReturn($stock);
        $salable = $this->createStub(IsProductSalableInterface::class);
        $salable->method('execute')->willReturn(true);
        $offers = new Offer($config, $options, $this->createStub(TimezoneInterface::class), $stockResolver, $salable);
        $products = new ProductGraph(
            $config, $attributes, $options, $pictures, $offers,
            $this->createStub(ReviewFactory::class), $this->createStub(CollectionFactory::class)
        );
        $store = $this->createStub(Store::class);
        $website = $this->createStub(Website::class);
        $website->method('getCode')->willReturn('base');
        $store->method('getWebsite')->willReturn($website);
        $store->method('getId')->willReturn(4);
        $store->method('getCurrentCurrencyCode')->willReturn('GBP');
        $store->method('getConfig')->willReturn('en_GB');
        $store->method('getBaseUrl')->willReturn('https://shop.test/gb/');
        $store->method('getName')->willReturn('Shop');
        return [
            new Markup(
                $config, $options, $pictures, $products, new Business($config, $options),
                new Social($config, $options, $attributes, $pictures),
                new Breadcrumbs($this->createStub(Data::class)), new Analytics($options), new Microdata()
            ),
            $store,
        ];
    }
}
