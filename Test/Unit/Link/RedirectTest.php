<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Link;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Link\EntityPaths;
use KramKit\SeoSuite\Model\Link\RuleParser;
use KramKit\SeoSuite\Model\Link\StorePath;
use KramKit\SeoSuite\Plugin\Link\Redirect;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\FrontController;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RedirectTest extends TestCase
{
    #[DataProvider('methods')]
    public function testExactRedirectResponse(string $method, int $code): void
    {
        $response = $this->createMock(HttpInterface::class);
        $response->expects(self::once())->method('setRedirect')->with('/gb/new', $code);
        $response->expects(self::once())->method('setBody')->with('');
        $plugin = $this->plugin("/old | /new | $code", response: $response);
        self::assertSame($response, $this->dispatch($plugin, $method, '/old', '/gb/old?utm=x'));
    }

    public static function methods(): iterable
    {
        yield ['GET', 301];
        yield ['HEAD', 302];
    }

    #[DataProvider('bypass')]
    public function testNativeDispatchForIneligibleRequest(string $method, string $path, string $uri, bool $ajax): void
    {
        self::assertSame('native', $this->dispatch($this->plugin('/old | /new | 301'), $method, $path, $uri, $ajax));
    }

    public static function bypass(): iterable
    {
        yield ['POST', '/old', '/old', false];
        yield ['OPTIONS', '/old', '/old', false];
        yield ['GET', '/old', '/old', true];
        yield ['GET', '/unknown', '/unknown', false];
        yield ['GET', '/Old', '/Old', false];
        yield ['GET', '/old/', '/old/', false];
        yield ['GET', '/old', '//old', false];
    }

    public function testAvoidsNativeRewriteRedirectAndMixedRuleCycle(): void
    {
        $rewrite = $this->createStub(UrlRewrite::class);
        $rewrite->method('getRedirectType')->willReturn(301);
        $finder = $this->createStub(UrlFinderInterface::class);
        $finder->method('findOneByData')->willReturnCallback(
            static fn (array $data) => $data['request_path'] === 'new' ? $rewrite : null
        );

        self::assertSame('native', $this->dispatch($this->plugin('/old | /new | 301', finder: $finder), 'GET', '/old', '/old'));
        self::assertSame(
            'native',
            $this->dispatch($this->plugin('/old | /next | 301', advanced: '/next | /old | 302 | 80 | | | 1'), 'GET', '/old', '/old')
        );
    }

    public function testExplicitManualRedirectDisablePreservesNativeDispatch(): void
    {
        $plugin = $this->plugin(
            '/old | /new | 301',
            advanced: '/old | /advanced | 302 | 50 | | | 1',
            enabled: '0'
        );
        self::assertSame('native', $this->dispatch($plugin, 'GET', '/old', '/old'));
    }

    private function dispatch(Redirect $plugin, string $method, string $path, string $uri, bool $ajax = false): mixed
    {
        $request = $this->createStub(Http::class);
        $request->method('getMethod')->willReturn($method);
        $request->method('getOriginalPathInfo')->willReturn($path);
        $request->method('getRequestUri')->willReturn($uri);
        $request->method('isAjax')->willReturn($ajax);
        return $plugin->aroundDispatch($this->createStub(FrontController::class), static fn () => 'native', $request);
    }

    private function plugin(
        string $rules,
        ?UrlFinderInterface $finder = null,
        ?HttpInterface $response = null,
        string $advanced = '',
        string $enabled = ''
    ): Redirect {
        $paths = new StorePath();
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(true);
        $scope->method('getValue')->willReturnMap([
            ['kramkit_seo/links/redirects', 'store', 4, $rules],
            ['kramkit_seo/links/advanced_redirects', 'store', 4, $advanced],
            ['kramkit_seo/links/redirects_enabled', 'store', 4, $enabled],
        ]);
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(4);
        $store->method('getBaseUrl')->willReturn('https://test.example/gb/');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $factory = $this->createMock(ResponseFactory::class);
        if ($response === null) {
            $factory->expects(self::never())->method('create');
        } else {
            $factory->expects(self::once())->method('create')->willReturn($response);
        }
        $finder ??= $this->createStub(UrlFinderInterface::class);
        $entities = new EntityPaths(
            $this->createStub(ProductRepositoryInterface::class),
            $this->createStub(CategoryRepositoryInterface::class),
            $this->createStub(GetPageByIdentifierInterface::class),
            $this->createStub(PageRepositoryInterface::class),
            $stores,
            $finder,
            $paths
        );
        return new Redirect(new Config($scope), $stores, new RuleParser($paths), $paths, $factory, $finder, $entities);
    }
}
