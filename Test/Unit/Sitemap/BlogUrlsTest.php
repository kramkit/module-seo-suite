<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Sitemap;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Sitemap\BlogUrls;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Sitemap\Model\SitemapItem;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class BlogUrlsTest extends TestCase
{
    public function testUsesScopedMageplazaHelperAndAheadworksItemsProvider(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(true);
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturnCallback(static fn (string $name): bool => $name !== 'Mirasvit_Blog');
        $mageplaza = new class {
            public const TYPE_POST = 'post';
            public const TYPE_CATEGORY = 'category';
            public const TYPE_TAG = 'tag';
            public const TYPE_TOPIC = 'topic';

            public function getRoute($storeId): string
            {
                return 'store-' . $storeId . '-blog';
            }

            public function getUrlSuffix($storeId): string
            {
                return '.html';
            }

            public function getPostList($storeId): array
            {
                return [
                    new DataObject(['url_key' => 'published-' . $storeId]),
                    new DataObject(['url_key' => 'excluded', 'meta_robots' => 'NOINDEX,FOLLOW']),
                ];
            }

            public function getObjectList($type, $storeId): array
            {
                return [new DataObject(['url_key' => $type . '-' . $storeId])];
            }
        };
        $aheadworks = new class {
            public function getItems23x(int $storeId): array
            {
                return [new SitemapItem('aheadworks/' . $storeId . '/post', '0.5', 'weekly')];
            }
        };
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::exactly(2))->method('get')->willReturnCallback(
            static fn (string $service): object => match ($service) {
                'Mageplaza\\Blog\\Helper\\Data' => $mageplaza,
                'Aheadworks\\Blog\\Model\\Sitemap\\ItemsProviderComposite' => $aheadworks,
            }
        );

        $urls = new BlogUrls(new Config($scope), $modules, $objects, $this->createStub(LoggerInterface::class));
        self::assertSame([
            'store-3-blog.html',
            'store-3-blog/post/published-3.html',
            'store-3-blog/category/category-3.html',
            'store-3-blog/tag/tag-3.html',
            'store-3-blog/topic/topic-3.html',
            'aheadworks/3/post',
        ], iterator_to_array($urls->get(3), false));
    }
}
