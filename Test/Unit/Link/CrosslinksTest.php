<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Link;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Landing\Ownership;
use KramKit\SeoSuite\Model\Link\Crosslinks;
use KramKit\SeoSuite\Model\Link\EntityPaths;
use KramKit\SeoSuite\Model\Link\HtmlLinker;
use KramKit\SeoSuite\Model\Link\RuleParser;
use KramKit\SeoSuite\Model\Link\StorePath;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Page;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use PHPUnit\Framework\TestCase;

final class CrosslinksTest extends TestCase
{
    private const HTML = '<p>boots boots boots boots boots</p>';

    public function testDefaultsAndContentLimitsPreserveLegacyRules(): void
    {
        $defaults = $this->links();
        self::assertSame('<p><a href="/gb/shoes">boots</a> boots boots boots boots</p>', $defaults->apply(self::HTML, 'cms:page'));

        $links = $this->links([
            'links/default_quota' => '5', 'links/limit_product' => '1',
            'links/limit_category' => '2', 'links/limit_cms_page' => '',
            'links/limit_cms_block' => '0', 'links/limit_landing' => '4',
        ]);
        foreach ([
            'product:short_description' => 1, 'category:description' => 2, 'cms:page' => 3,
            'cms:block' => 0, 'landing:content' => 4,
        ] as $scope => $count) {
            self::assertSame($count, substr_count($links->apply(self::HTML, $scope), '<a '), $scope);
        }
    }

    public function testTargetRelationQuotaAndPriorityForSimpleRules(): void
    {
        $links = $this->links([
            'links/default_target' => '_blank', 'links/default_rel' => 'nofollow,ugc', 'links/default_quota' => '2',
            'links/default_priority' => '90', 'links/limit' => '2',
            'links/advanced_keywords' => 'boots | /alternate | cms:page | 80 | 1 | | _self | |',
        ]);
        $anchor = '<a href="/gb/shoes" target="_blank" rel="nofollow ugc noopener">boots</a>';
        self::assertSame("<p>$anchor $anchor boots boots boots</p>", $links->apply(self::HTML, 'cms:page'));
    }

    public function testEnableFlagsAndLegacyZeroLimit(): void
    {
        $values = ['links/advanced_keywords' => 'boots | /alternate | cms:page | 80 | 1 | | | |'];
        self::assertSame(self::HTML, $this->links(['links/crosslinks_enabled' => '0'] + $values)->apply(self::HTML, 'cms:page'));
        self::assertSame(self::HTML, $this->links(['links/limit' => '0', 'links/limit_cms_page' => '4'] + $values)->apply(self::HTML, 'cms:page'));

        foreach (['links/default_status', 'links/default_quota'] as $key) {
            $result = $this->links([$key => '0'] + $values)->apply(self::HTML, 'cms:page');
            self::assertStringContainsString('href="/gb/alternate"', $result);
            self::assertStringNotContainsString('href="/gb/shoes"', $result);
        }
    }

    public function testLandingRuleAndPublishedProfileSelectLandingLimit(): void
    {
        $settings = ['links/limit_landing' => '0', 'general/rules' => '[{"type":"brand","path":"/offer","title":"Brand"}]'];
        $links = $this->links($settings);
        $page = (new \ReflectionClass(Page::class))->newInstanceWithoutConstructor();
        $page->setContent('<p>boots</p>');
        self::assertSame(self::HTML, $links->apply(self::HTML, 'cms:page', $page));
        self::assertSame(self::HTML, $links->apply(self::HTML, 'cms:block', null, true));
        self::assertStringContainsString('href="/gb/shoes"', $links->apply(self::HTML, 'cms:block'));

        $owned = $this->links(['links/limit_landing' => '0']);
        $page->setContent((new Ownership())->stamp(4, 'landing:sale', ['content' => '<p>boots</p>']));
        self::assertSame(self::HTML, $owned->apply(self::HTML, 'cms:page', $page));
    }

    public function testAllowlistedAdvancedExternalTargetStillWorksInLandingContent(): void
    {
        $config = [
            'links/default_status' => '0',
            'links/advanced_keywords' => 'boots | external:https://partner.example.org/boots | landing:content | | | | | |',
        ];
        self::assertSame(self::HTML, $this->links($config)->apply(self::HTML, 'landing:content'));
        self::assertStringContainsString(
            'href="https://partner.example.org/boots"',
            $this->links(['links/external_hosts' => 'partner.example.org'] + $config)->apply(self::HTML, 'landing:content')
        );
    }

    private function links(array $overrides = []): Crosslinks
    {
        $values = $overrides + ['links/limit' => '3', 'links/keywords' => 'boots | /shoes'];
        $source = $this->createStub(ScopeConfigInterface::class);
        $source->method('isSetFlag')->willReturn(true);
        $source->method('getValue')->willReturnCallback(static fn (string $path): string => $values[substr($path, strlen(Config::PREFIX))] ?? '');
        $config = new Config($source);
        $http = $this->createStub(Http::class);
        $http->method('getOriginalPathInfo')->willReturn('/offer');
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(4);
        $store->method('getBaseUrl')->willReturn('https://shop.test/gb/');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $paths = new StorePath();
        $entities = new EntityPaths(
            $this->createStub(ProductRepositoryInterface::class),
            $this->createStub(CategoryRepositoryInterface::class),
            $this->createStub(GetPageByIdentifierInterface::class),
            $this->createStub(PageRepositoryInterface::class),
            $stores,
            $this->createStub(UrlFinderInterface::class),
            $paths
        );
        $text = new Text();
        return new Crosslinks(
            $config, $stores, $http, new RuleParser($paths), $paths, $entities, new HtmlLinker(),
            new Composer($config, new Rules($text), $text), new Ownership()
        );
    }
}
