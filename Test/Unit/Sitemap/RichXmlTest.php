<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Sitemap;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Alternates;
use KramKit\SeoSuite\Model\Sitemap\AdditionalMetadata;
use KramKit\SeoSuite\Model\Sitemap\AdditionalUrls;
use KramKit\SeoSuite\Model\Sitemap\Stylesheet;
use KramKit\SeoSuite\Model\Url\Address;
use KramKit\SeoSuite\Model\Sitemap\RichXml;
use KramKit\SeoSuite\Model\Sitemap\VideoEntries;
use KramKit\SeoSuite\Model\Sitemap\XmlEligibility;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Sitemap\Model\ResourceModel\Catalog\Batch\Product;
use Magento\Sitemap\Model\ResourceModel\Catalog\Batch\ProductFactory;
use Magento\Sitemap\Model\ResourceModel\Catalog\Category;
use Magento\Sitemap\Model\ResourceModel\Catalog\CategoryFactory;
use Magento\Sitemap\Model\ResourceModel\Cms\Page;
use Magento\Sitemap\Model\ResourceModel\Cms\PageFactory;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class RichXmlTest extends TestCase
{
    public function testWritesConfiguredMetadataOnlyForNewStandaloneUrls(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(static fn (string $path): bool => in_array($path, [
            'kramkit_seo/general/enabled', 'kramkit_seo/sitemap/xml', 'kramkit_seo/sitemap/xml_rich',
        ], true));
        $scope->method('getValue')->willReturnCallback(static fn (string $path): string => match ($path) {
            'kramkit_seo/sitemap/extra' => "from-catalog.html\nstandalone.html",
            'kramkit_seo/sitemap/extra_priority' => '0.75',
            'kramkit_seo/sitemap/extra_changefreq' => 'monthly',
            default => '',
        });
        $config = new Config($scope);
        $eligibility = $this->createStub(XmlEligibility::class);
        $eligibility->method('standalone')->willReturn([
            'from-catalog.html' => 'from-catalog.html',
            'standalone.html' => 'standalone.html',
        ]);
        $categories = $this->createStub(CategoryFactory::class);
        $categoryResource = $this->createStub(Category::class);
        $categoryResource->method('getCollection')->willReturn([]);
        $categories->method('create')->willReturn($categoryResource);
        $pages = $this->createStub(PageFactory::class);
        $pageResource = $this->createStub(Page::class);
        $pageResource->method('getCollection')->willReturn([]);
        $pages->method('create')->willReturn($pageResource);
        $products = $this->createStub(ProductFactory::class);
        $productResource = $this->createStub(Product::class);
        $productResource->method('getCollection')->willReturn((static function (): \Generator {
            yield new DataObject(['id' => 7, 'url' => 'from-catalog.html']);
        })());
        $products->method('create')->willReturn($productResource);
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(3);
        $store->method('isActive')->willReturn(true);
        $store->method('getBaseUrl')->willReturn('https://shop.example/gb/');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $urls = $this->createStub(AdditionalUrls::class);
        $urls->method('get')->willReturn([
            'from-catalog.html' => 'from-catalog.html',
            'standalone.html' => 'standalone.html',
        ]);
        $urls->method('excluded')->willReturn([]);
        $stylesheet = $this->createStub(Stylesheet::class);
        $stylesheet->method('enabled')->willReturn(true);
        $stylesheet->method('instruction')->willReturn('type="text/xsl" href="sitemap.xsl"');
        $export = new RichXml(
            $config,
            $categories,
            $products,
            $pages,
            (new ReflectionClass(Alternates::class))->newInstanceWithoutConstructor(),
            $eligibility,
            new AdditionalMetadata($config),
            $urls,
            new Address($config, $stores),
            $stylesheet,
            $this->createStub(VideoEntries::class),
            $this->createStub(Emulation::class)
        );

        $stream = fopen('php://memory', 'w+');
        try {
            $export->export($store, $stream, 'sitemap.xsl');
            rewind($stream);
            $contents = stream_get_contents($stream);
            self::assertStringContainsString('<?xml-stylesheet type="text/xsl" href="sitemap.xsl"?>', $contents);
            $xml = simplexml_load_string($contents);
        } finally {
            fclose($stream);
        }
        self::assertCount(2, $xml->url);
        self::assertSame('https://shop.example/gb/from-catalog.html', (string) $xml->url[0]->loc);
        self::assertFalse(isset($xml->url[0]->priority) || isset($xml->url[0]->changefreq));
        self::assertSame('https://shop.example/gb/standalone.html', (string) $xml->url[1]->loc);
        self::assertSame('0.8', (string) $xml->url[1]->priority);
        self::assertSame('monthly', (string) $xml->url[1]->changefreq);
    }

    public function testPlayerLinksAreRestrictedToRecognizedVideoOrigins(): void
    {
        self::assertSame('https://www.youtube.com/embed/abcdefghijk', VideoEntries::player(
            'https://www.youtube.com/watch?v=abcdefghijk&t=10'
        ));
        self::assertSame('https://www.youtube.com/embed/abcdefghijk', VideoEntries::player('https://youtu.be/abcdefghijk'));
        self::assertSame('https://player.vimeo.com/video/123', VideoEntries::player('https://vimeo.com/123'));
        self::assertNull(VideoEntries::player('https://youtube.com.example.org/watch?v=abcdefghijk'));
        self::assertNull(VideoEntries::player('https://user@youtube.com/watch?v=abcdefghijk'));
        self::assertNull(VideoEntries::player('https://youtube.com/watch?v[]=abcdefghijk'));
        self::assertFalse(RichXml::webUrl('https://example.org/a b'));
        self::assertFalse(RichXml::webUrl('https://example.org/a\\b'));
        self::assertTrue(RichXml::webUrl('https://example.org/café-video'));
    }
}
