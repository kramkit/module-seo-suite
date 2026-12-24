<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Sitemap;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Sitemap\AdditionalMetadata;
use KramKit\SeoSuite\Model\Sitemap\AdditionalUrls;
use KramKit\SeoSuite\Model\Sitemap\BatchItems;
use KramKit\SeoSuite\Model\Sitemap\BatchProductConfigReader;
use KramKit\SeoSuite\Model\Sitemap\XmlEligibility;
use KramKit\SeoSuite\Model\Sitemap\XmlItems;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Sitemap\Model\Batch\Sitemap;
use Magento\Sitemap\Model\ItemProvider\Composite;
use Magento\Sitemap\Model\ItemProvider\StoreUrl;
use Magento\Sitemap\Model\ResourceModel\Catalog\Batch\Product;
use Magento\Sitemap\Model\SitemapItem;
use Magento\Sitemap\Model\SitemapItemInterfaceFactory;
use PHPUnit\Framework\TestCase;

final class XmlItemsTest extends TestCase
{
    public function testStandardScopeAndExclusionPrecedence(): void
    {
        $factory = $this->createMock(SitemapItemInterfaceFactory::class);
        $factory->expects(self::once())->method('create')
            ->with(['url' => 'new.html', 'priority' => '0.0', 'changeFrequency' => 'daily'])
            ->willReturn(new SitemapItem('new.html', '0.0', 'daily'));
        $home = new SitemapItem('', '1.0', 'daily');
        $first = new SitemapItem('keep.html', '0.6', 'monthly');
        $duplicate = new SitemapItem('/keep.html', '0.5', 'weekly');
        $removed = new SitemapItem('removed.html', '0.5', 'weekly');
        $items = [$home, $removed, $first, $duplicate];
        $subject = new Composite();
        $config = $this->config();
        $plugin = new XmlItems($config, $factory, $this->eligibility(), new AdditionalMetadata($config), $this->additionalUrls());

        self::assertSame($items, $plugin->afterGetItems($subject, $items, 2));
        $result = $plugin->afterGetItems($subject, $items, '3');
        self::assertSame($first, $result[0]);
        self::assertSame(['keep.html', 'new.html'], array_map(static fn (SitemapItem $item) => $item->getUrl(), $result));
    }

    public function testBatchFiltersResourcesLazilyAndRestoresScopeAfterError(): void
    {
        $batch = new class extends Sitemap {
            public function __construct()
            {
                $this->setData('store_id', '3');
            }
        };
        $storeProvider = $this->createStub(StoreUrl::class);
        $resource = $this->createStub(Product::class);
        $config = $this->config();
        $plugin = new BatchItems($config, $this->eligibility(), new AdditionalMetadata($config), $this->additionalUrls());
        $nativeScope = $this->createStub(ScopeConfigInterface::class);
        $nativeScope->method('getValue')->willReturnCallback(static fn (string $path): string => match ($path) {
            'sitemap/product/priority' => '0.9',
            'sitemap/product/changefreq' => 'monthly',
        });
        $reader = new BatchProductConfigReader($nativeScope, $plugin);
        $home = new SitemapItem('', '1.0', 'daily');
        $kept = new SitemapItem('keep.html', '0.6', 'monthly');

        $consumed = [];
        $products = (static function () use (&$consumed): \Generator {
            foreach (['keep.html', 'removed.html', 'product.html'] as $path) {
                $consumed[] = $path;
                yield new DataObject(['url' => $path]);
            }
        })();
        try {
            $plugin->aroundGenerateXml($batch, static function () use (
                $plugin,
                $storeProvider,
                $resource,
                $reader,
                $home,
                $kept,
                $products,
                &$consumed
            ): never {
                self::assertSame([$kept], $plugin->afterGetItems($storeProvider, [$home, $kept], 3));
                $stream = $plugin->afterGetCollection($resource, $products, 3);
                self::assertSame([], $consumed);
                self::assertSame('product.html', $stream->current()->getUrl());
                self::assertSame('0.9', $reader->getPriority(3));
                self::assertSame('monthly', $reader->getChangeFrequency(3));
                $stream->next();
                self::assertSame('new.html', $stream->current()->getUrl());
                self::assertSame('0.0', $reader->getPriority(3));
                self::assertSame('daily', $reader->getChangeFrequency(3));
                self::assertSame('0.9', $reader->getPriority(4));
                self::assertSame('monthly', $reader->getChangeFrequency(4));
                throw new \RuntimeException('write failed');
            });
            self::fail('The write failure should propagate.');
        } catch (\RuntimeException $exception) {
            self::assertSame('write failed', $exception->getMessage());
        }

        self::assertSame([$home], $plugin->afterGetItems($storeProvider, [$home], 3));
        self::assertSame('0.9', $reader->getPriority(3));
        self::assertSame('monthly', $reader->getChangeFrequency(3));
    }

    private function config(): Config
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $type, int $id): bool => $type === 'store' && $id === 3
        );
        $scope->method('getValue')->willReturnCallback(static function (string $path, string $type, int $id): string {
            self::assertSame('store', $type);
            self::assertSame(3, $id);
            return match ($path) {
                'kramkit_seo/sitemap/exclude' => "/\nremoved.html",
                'kramkit_seo/sitemap/extra' => "keep.html\n/removed.html\nnew.html\n/new.html\nnoindex.html\nhttps://example.org",
                'kramkit_seo/sitemap/extra_priority' => '0',
                'kramkit_seo/sitemap/extra_changefreq' => 'daily',
            };
        });
        return new Config($scope);
    }

    private function additionalUrls(): AdditionalUrls
    {
        $urls = $this->createStub(AdditionalUrls::class);
        $urls->method('get')->willReturn([
            'keep.html' => 'keep.html',
            'removed.html' => 'removed.html',
            'new.html' => 'new.html',
            'noindex.html' => 'noindex.html',
        ]);
        $urls->method('excluded')->willReturn(['' => '', 'removed.html' => 'removed.html']);
        return $urls;
    }

    private function eligibility(): XmlEligibility
    {
        $eligibility = $this->createMock(XmlEligibility::class);
        $eligibility->expects(self::once())
            ->method('standalone')
            ->with(['keep.html' => 'keep.html', 'new.html' => 'new.html', 'noindex.html' => 'noindex.html'], 3)
            ->willReturn(['keep.html' => 'keep.html', 'new.html' => 'new.html']);
        return $eligibility;
    }
}
