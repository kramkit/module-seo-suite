<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Faq;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Faq\Management;
use KramKit\SeoSuite\Model\Faq\Placement;
use KramKit\SeoSuite\Model\Faq\Settings;
use KramKit\SeoSuite\Observer\Faq\SaveAssignments;
use KramKit\SeoSuite\Plugin\Faq\EntityForm;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Catalog\Ui\DataProvider\Product\Form\ProductDataProvider;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\TestCase;

final class EntityAssignmentsTest extends TestCase
{
    public function testProductFormUsesProductScopeAndKeepsPostedDraftSelections(): void
    {
        $form = $this->createStub(ProductDataProvider::class);
        $placement = $this->createMock(Placement::class);
        $placement->expects(self::once())->method('options')->with(2)->willReturn([['value' => '7', 'label' => 'Block']]);
        $placement->expects(self::once())->method('assignments')->with('product', 10, 2)->willReturn(['7']);
        $request = $this->createMock(RequestInterface::class);
        $request->expects(self::exactly(3))->method('getParam')->with('store')->willReturn('2');
        $plugin = new EntityForm($placement, $this->settings(), $this->authorization(), $request);

        $meta = $plugin->afterGetMeta($form, []);
        self::assertSame('data.product', $meta['kramkit_faq']['arguments']['data']['config']['dataScope']);
        self::assertSame(['7'], $plugin->afterGetData($form, [10 => ['product' => []]])[10]['product'][Placement::GROUPS_FIELD]);
        self::assertSame(['8'], $plugin->afterGetData($form, [
            10 => ['product' => [Placement::GROUPS_FIELD => ['8']]],
        ])[10]['product'][Placement::GROUPS_FIELD]);
    }

    public function testSaveEventUsesDataObjectAndRegistersPostCommitInvalidation(): void
    {
        $resource = $this->createMock(ProductResource::class);
        $resource->expects(self::once())->method('addCommitCallback')->with(self::isInstanceOf(\Closure::class));
        $product = $this->createPartialMock(Product::class, ['getId', 'getStoreId', 'getResource']);
        $product->method('getId')->willReturn(10);
        $product->method('getStoreId')->willReturn(2);
        $product->expects(self::once())->method('getResource')->willReturn($resource);
        $product->setData(Placement::APPLY_FIELD, '1');
        $product->setData(Placement::GROUPS_FIELD, ['7', '8', '7']);

        $placement = $this->createMock(Placement::class);
        $placement->expects(self::once())->method('replace')->with('product', 10, 2, [7, 8]);
        $management = $this->createMock(Management::class);
        $management->expects(self::never())->method('invalidate');
        $observer = new SaveAssignments($placement, $management, $this->settings(), $this->authorization());
        $observer->execute(new Observer(['event' => new Event(['data_object' => $product])]));

        self::assertFalse($product->hasData(Placement::GROUPS_FIELD));
        self::assertFalse($product->hasData(Placement::APPLY_FIELD));
    }

    private function authorization(): AuthorizationInterface
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        return $authorization;
    }

    private function settings(): Settings
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturn('');
        return new Settings(new Config($scope));
    }
}
