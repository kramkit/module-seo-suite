<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Link;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Link\DeletedRedirects;
use KramKit\SeoSuite\Model\Link\EntityPaths;
use KramKit\SeoSuite\Model\Link\RuleParser;
use KramKit\SeoSuite\Model\Link\StorePath;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use PHPUnit\Framework\TestCase;

final class DeletedRedirectsTest extends TestCase
{
    public function testCaptureInsideNativeDeleteTransactionForEnabledStoreOnly(): void
    {
        $db = $this->createMock(AdapterInterface::class);
        $db->method('getTransactionLevel')->willReturn(1);
        $db->expects(self::once())->method('insertOnDuplicate')->with(
            'kramkit_seo_deleted_redirect',
            self::callback(static fn (array $rows): bool => count($rows) === 1
                && $rows[0]['store_id'] === 4 && $rows[0]['category_id'] === 13
                && $rows[0]['fallback_category_id'] === 0 && $rows[0]['request_path'] === 'old.html'
                && $rows[0]['expires_at'] > gmdate('Y-m-d H:i:s')
                && preg_match('/^[a-f0-9]{32}$/D', $rows[0]['revision']) === 1),
            ['category_id', 'fallback_category_id', 'expires_at', 'revision']
        );

        $rewrite = $this->createStub(UrlRewrite::class);
        $rewrite->method('getStoreId')->willReturn(4);
        $rewrite->method('getRequestPath')->willReturn('old.html');
        $rewrite->method('getMetadata')->willReturn(['category_id' => 13]);
        $finder = $this->createMock(UrlFinderInterface::class);
        $finder->expects(self::once())->method('findAllByData')->with([
            'entity_type' => 'product', 'entity_id' => 9, 'redirect_type' => 0, 'store_id' => [4],
        ])->willReturn([$rewrite]);

        $this->service($db, $finder)->capture($this->product());
    }

    public function testCaptureOutsideNativeTransactionMakesNoChanges(): void
    {
        $db = $this->createMock(AdapterInterface::class);
        $db->method('getTransactionLevel')->willReturn(0);
        $db->expects(self::never())->method('insertOnDuplicate');
        $finder = $this->createMock(UrlFinderInterface::class);
        $finder->expects(self::never())->method('findAllByData');
        $this->service($db, $finder)->capture($this->product());
    }

    public function testPurgeOnlyDeletesExpiredRowsInAnEnabledStore(): void
    {
        $db = $this->createMock(AdapterInterface::class);
        $db->expects(self::once())->method('delete')->with(
            'kramkit_seo_deleted_redirect',
            self::callback(static fn (array $conditions): bool => $conditions['store_id = ?'] === 4
                && abs(strtotime($conditions['expires_at <= ?'] . ' UTC') - time()) <= 2)
        );
        $this->service($db, $this->createStub(UrlFinderInterface::class))->purge();
    }

    private function product(): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(9);
        $product->method('getCategoryIds')->willReturn([]);
        return $product;
    }

    private function service(AdapterInterface $db, UrlFinderInterface $finder): DeletedRedirects
    {
        $resources = $this->createStub(ResourceConnection::class);
        $resources->method('getConnection')->willReturn($db);
        $resources->method('getTableName')->willReturnArgument(0);

        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scope, int $id): bool => $id === 4
        );
        $scope->method('getValue')->willReturn('');
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(4);
        $store->method('getIsActive')->willReturn(true);
        $disabledStore = $this->createStub(Store::class);
        $disabledStore->method('getId')->willReturn(3);
        $disabledStore->method('getIsActive')->willReturn(true);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStores')->willReturn([$store, $disabledStore]);

        $paths = new StorePath();
        $entities = new EntityPaths(
            $this->createStub(ProductRepositoryInterface::class),
            $this->createStub(CategoryRepositoryInterface::class),
            $this->createStub(GetPageByIdentifierInterface::class),
            $this->createStub(PageRepositoryInterface::class),
            $stores,
            $finder,
            $paths
        );
        return new DeletedRedirects(
            new Config($scope),
            $resources,
            $stores,
            $finder,
            $paths,
            $entities,
            new RuleParser($paths)
        );
    }
}
