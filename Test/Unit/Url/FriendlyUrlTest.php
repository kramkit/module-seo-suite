<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Url;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Link\StorePath;
use KramKit\SeoSuite\Model\Url\CatalogRoute;
use KramKit\SeoSuite\Model\Url\Codec;
use KramKit\SeoSuite\Model\Url\FriendlyLinks;
use KramKit\SeoSuite\Model\Url\Settings;
use KramKit\SeoSuite\Plugin\Url\Dispatch;
use KramKit\SeoSuite\Plugin\Url\StoreSwitch;
use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Eav\Api\Data\AttributeOptionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\FrontController;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseFactory;
use Magento\Framework\Module\Manager;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Model\StoreSwitcher\RewriteUrl;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use PHPUnit\Framework\TestCase;

final class FriendlyUrlTest extends TestCase
{
    public function testCodecRoundTripAndPreservationOfOtherParameters(): void
    {
        $codec = new Codec(new StorePath(), 'l', 'page', Codec::parseAliases('color | 49 | blue'));
        $result = $codec->encode(
            '/gear/shoes.html',
            ['size' => '25', 'color' => '49', 'p' => '3', 'utm_source' => 'campaign', 'product_list_limit' => '20'],
            true,
            true,
            static fn (string $attribute): bool => in_array($attribute, ['color', 'size'], true)
        );
        self::assertSame([
            'path' => '/gear/shoes.html/l/color/blue/size/25/page/3',
            'query' => ['utm_source' => 'campaign', 'product_list_limit' => '20'],
        ], $result);
        self::assertSame(
            ['base' => '/gear/shoes.html', 'filters' => ['color' => '49', 'size' => '25'], 'page' => '3'],
            $codec->decode($result['path'])[0]
        );
        self::assertSame([], $codec->decode('/checkout/l/color/blue'));
        self::assertSame([], $codec->decode('/gear/shoes.html/l/color/%2f'));
        self::assertSame([], $codec->decode('/gear/shoes.html/l/color/blue/color/49'));
    }

    public function testGeneratedUrlKeepsNativeRewriteStorePrefixAndQuery(): void
    {
        [$settings, $catalog, $paths, $store] = $this->services(['filters' => true, 'pager' => true]);
        $links = new FriendlyLinks($settings, $catalog, $paths);
        self::assertSame(
            'https://shop.test/gb/shoes.html/l/color/blue/p/2?utm_source=mail#products',
            $links->rewrite('https://shop.test/gb/shoes.html?color=49&p=2&utm_source=mail#products', $store)
        );
        self::assertSame(
            'https://different.test/gb/shoes.html?color=49',
            $links->rewrite('https://different.test/gb/shoes.html?color=49', $store)
        );
        self::assertSame(
            'https://shop.test/gb/shoes.html?color=invalid',
            $links->rewrite('https://shop.test/gb/shoes.html?color=invalid', $store)
        );
    }

    public function testFriendlyDispatchSuppliesDecodedNativeParameters(): void
    {
        [$settings, $catalog, $paths, $store] = $this->services(['filters' => true, 'pager' => true]);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $factory = $this->createMock(ResponseFactory::class);
        $factory->expects(self::never())->method('create');
        $dispatch = new Dispatch($settings, $stores, $paths, $catalog, $factory);

        $request = $this->createMock(Http::class);
        $request->method('getOriginalPathInfo')->willReturn('/shoes.html/l/color/blue/p/2');
        $request->method('getRequestUri')->willReturn('/gb/shoes.html/l/color/blue/p/2?utm=x');
        $request->method('getMethod')->willReturn('GET');
        $request->method('getQueryValue')->willReturn(['utm' => 'x']);
        $request->expects(self::once())->method('setPathInfo')->with('/shoes.html');
        $request->expects(self::once())->method('setQueryValue')->with(['color' => '49', 'p' => '2']);
        self::assertSame('native', $dispatch->aroundDispatch($this->createStub(FrontController::class), static fn () => 'native', $request));
    }

    public function testReverseRedirectUsesNativeQueryAndNoForwardLoop(): void
    {
        [$settings, $catalog, $paths, $store] = $this->services(['reverse' => true, 'redirect_query' => true]);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $response = $this->createMock(HttpInterface::class);
        $response->expects(self::once())->method('setRedirect')->with('/gb/shoes.html?utm=x&color=49&p=2', 301);
        $factory = $this->createMock(ResponseFactory::class);
        $factory->expects(self::once())->method('create')->willReturn($response);
        $dispatch = new Dispatch($settings, $stores, $paths, $catalog, $factory);

        $request = $this->createStub(Http::class);
        $request->method('getOriginalPathInfo')->willReturn('/shoes.html/l/color/blue/p/2');
        $request->method('getRequestUri')->willReturn('/gb/shoes.html/l/color/blue/p/2?utm=x');
        $request->method('getMethod')->willReturn('HEAD');
        $request->method('getQueryValue')->willReturn(['utm' => 'x']);
        self::assertSame($response, $dispatch->aroundDispatch($this->createStub(FrontController::class), static fn () => null, $request));
    }

    public function testStoreCanDelegateFriendlyUrlsWithoutLosingRules(): void
    {
        [$settings] = $this->services(['filters' => true, 'pager' => true, 'reverse' => true, 'external_owner' => true]);
        self::assertNull($settings->options(4));
        [$other] = $this->services(['pager' => true]);
        self::assertTrue($other->options(5)['pager']);
    }

    public function testActiveLayerNavigationOwnsFriendlyUrls(): void
    {
        [$settings] = $this->services(['filters' => true, 'pager' => true], true);
        self::assertNull($settings->options(4));
    }

    public function testStoreSwitchPassesTheNativeCategoryToMagento(): void
    {
        [$settings, $catalog, $paths, $source] = $this->services(['filters' => true, 'pager' => true]);
        $target = $this->createStub(Store::class);
        $target->method('getBaseUrl')->willReturn('https://shop.test/en/');
        $plugin = new StoreSwitch($settings, $paths, $catalog);
        self::assertSame(
            [$source, $target, 'https://shop.test/en/shoes.html'],
            $plugin->beforeSwitch(
                $this->createStub(RewriteUrl::class),
                $source,
                $target,
                'https://shop.test/gb/shoes.html/l/color/blue/p/2'
            )
        );
    }

    /** @return array{Settings, CatalogRoute, StorePath, Store} */
    private function services(array $enabled, bool $layerNavigation = false): array
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => $path === 'kramkit_seo/general/enabled'
                || ($layerNavigation && $path === 'kramkit_navigation/general/enabled')
                || ($enabled[basename($path)] ?? false)
        );
        $scope->method('getValue')->willReturnCallback(
            static fn (string $path): string => $path === 'kramkit_seo/urls/aliases' ? 'color | 49 | blue' : ''
        );
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturnCallback(
            static fn (string $name): bool => $layerNavigation && $name === 'KramKit_LayerNavigation'
        );
        $paths = new StorePath();
        $settings = new Settings(new Config($scope), $scope, $modules, $paths);

        $native = $this->createStub(UrlRewrite::class);
        $native->method('getEntityType')->willReturn('category');
        $native->method('getTargetPath')->willReturn('catalog/category/view/id/42');
        $native->method('getRedirectType')->willReturn(0);
        $finder = $this->createStub(UrlFinderInterface::class);
        $finder->method('findOneByData')->willReturnCallback(static fn (array $data) => $data['request_path'] === 'shoes.html' ? $native : null);
        $option = $this->createStub(AttributeOptionInterface::class);
        $option->method('getValue')->willReturn('49');
        $attribute = $this->createStub(ProductAttributeInterface::class);
        $attribute->method('getFrontendInput')->willReturn('select');
        $attribute->method('getIsFilterable')->willReturn(1);
        $attribute->method('getOptions')->willReturn([$option]);
        $attributes = $this->createStub(ProductAttributeRepositoryInterface::class);
        $attributes->method('get')->willReturnCallback(
            static fn (string $code) => $code === 'color' ? $attribute : throw new \Magento\Framework\Exception\NoSuchEntityException()
        );
        $catalog = new CatalogRoute($finder, $attributes, $paths);
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(4);
        $store->method('getBaseUrl')->willReturn('https://shop.test/gb/');
        return [$settings, $catalog, $paths, $store];
    }
}
