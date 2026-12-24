<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Bulk;

use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Audit\WriteMetadata;
use KramKit\SeoSuite\Model\Bulk\Entities;
use KramKit\SeoSuite\Model\Bulk\Fields;
use KramKit\SeoSuite\Model\Bulk\Job;
use KramKit\SeoSuite\Model\Bulk\Manifest;
use KramKit\SeoSuite\Model\Bulk\Paths;
use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\EntityData;
use KramKit\SeoSuite\Model\Page\ProductConditions;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Catalog\Helper\Data as CatalogConfig;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as Attributes;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as Products;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filter\TranslitUrl;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class GalleryJobTest extends TestCase
{
    public function testScheduledPreviewApplyRetryAndRestoreUseStoreImageStates(): void
    {
        $states = $this->states();
        [$job, $store] = $this->job($states, baseWrites: 2);
        $preview = $job->preview($store, 'product', [42], null, false, true);
        $row = $preview['plan']['rows'][0];
        self::assertSame(2, $preview['plan']['version']);
        self::assertSame(['alt' => 'Boot photo 1'], $row['after']);
        self::assertSame([
            ['id' => 9, 'file' => '/side.jpg', 'position' => 2, 'roles' => [],
                'before' => ['value' => 'Default side', 'local' => false], 'after' => 'Boot photo 2'],
            ['id' => 10, 'file' => '/sole.jpg', 'position' => 3, 'roles' => ['thumbnail'],
                'before' => ['value' => 'Original sole', 'local' => true], 'after' => 'Boot photo 3'],
        ], $row['gallery']);

        self::assertSame(1, $job->apply($store, $preview['plan'])['changed']);
        self::assertSame(['value' => 'Boot photo 2', 'local' => true], $states[9]);
        self::assertSame(['value' => 'Boot photo 3', 'local' => true], $states[10]);
        self::assertSame(0, $job->apply($store, $preview['plan'])['changed']);
        self::assertSame(1, $job->apply($store, $preview['plan'], true)['changed']);
        self::assertSame($this->states(), $states);
        self::assertSame(0, $job->apply($store, $preview['plan'], true)['changed']);
    }

    public function testOnlyReviewedImagesAreAppliedAndStaleLabelsPreventAllWrites(): void
    {
        $states = $this->states();
        [$job, $store] = $this->job($states, baseWrites: 0);
        $preview = $job->preview($store, 'product', [42], null, false, allowedFields: ['title']);
        self::assertSame([], $preview['plan']['rows']);
        $preview = $job->preview($store, 'product', [42], null, false, allowedFields: ['alt']);
        self::assertSame('Storefront label 2', $preview['plan']['rows'][0]['gallery'][0]['after']);
        $states[10] = ['value' => 'Changed after preview', 'local' => true];
        $original = $states;

        try {
            $job->apply($store, $preview['plan']);
            self::fail('A stale gallery plan must fail.');
        } catch (LocalizedException $exception) {
            self::assertStringContainsString('/sole.jpg changed', $exception->getMessage());
        }
        self::assertSame($original, $states);
    }

    public function testOnlyGalleryLabelsCanBeSavedWithoutWritingTheProductEntity(): void
    {
        $states = [8 => ['value' => 'Existing base', 'local' => true], 9 => ['value' => '', 'local' => false],
            10 => ['value' => 'Existing sole', 'local' => true]];
        [$job, $store] = $this->job($states, baseWrites: 0);
        $preview = $job->preview($store, 'product', [42], null, true);
        self::assertSame([], $preview['plan']['rows'][0]['after']);
        self::assertSame([9], array_column($preview['plan']['rows'][0]['gallery'], 'id'));
        self::assertSame(1, $job->apply($store, $preview['plan'])['changed']);
        self::assertSame(['value' => 'Storefront label 2', 'local' => true], $states[9]);
        self::assertSame(1, $job->apply($store, $preview['plan'], true)['changed']);
        self::assertSame(['value' => '', 'local' => false], $states[9]);
    }

    public function testGalleryVerificationFailureRollsBackSavedLabels(): void
    {
        $states = [8 => ['value' => 'Existing base', 'local' => true], 9 => ['value' => '', 'local' => false],
            10 => ['value' => 'Existing sole', 'local' => true]];
        $original = $states;
        [$job, $store] = $this->job($states, baseWrites: 0, failGalleryVerification: true);
        $preview = $job->preview($store, 'product', [42], null, true);
        try {
            $job->apply($store, $preview['plan']);
            self::fail('A gallery label write must be verified.');
        } catch (LocalizedException $exception) {
            self::assertStringContainsString('could not save the reviewed gallery label', $exception->getMessage());
        }
        self::assertSame($original, $states);
    }

    /** @return array<int, array{value:string,local:bool}> */
    private function states(): array
    {
        return [
            8 => ['value' => 'Original base', 'local' => false],
            9 => ['value' => 'Default side', 'local' => false],
            10 => ['value' => 'Original sole', 'local' => true],
        ];
    }

    /** @return array{Job,Store} */
    private function job(array &$states, int $baseWrites, bool $failGalleryVerification = false): array
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(true);
        $scope->method('getValue')->willReturnCallback(static fn (string $path, string $type, ?int $id): string =>
            $path === 'kramkit_seo/general/rules' && $id === 3
                ? '[{"type":"product","gallery":"Boot photo {image.position}","cron":true},'
                    . '{"type":"product","gallery":"Storefront label {image.position}","priority":10}]'
                : '');
        $config = new Config($scope);
        $text = new Text();
        $fields = new Fields($this->createStub(TranslitUrl::class));

        $product = $this->getMockBuilder(Product::class)->disableOriginalConstructor()->onlyMethods(['getId', 'getSku'])->getMock();
        $product->method('getId')->willReturn(42);
        $product->expects(self::atLeastOnce())->method('getSku')->willReturn('boot');
        $product->setData('category_ids', [2]);
        $website = $this->createStub(Website::class);
        $website->method('getName')->willReturn('Main');
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(3);
        $store->method('getCode')->willReturn('gb');
        $store->method('getBaseUrl')->willReturn('https://shop.example/gb/');
        $store->method('getWebsite')->willReturn($website);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $state = $this->createStub(State::class);
        $state->method('emulateAreaCode')->willReturnCallback(static fn (string $area, callable $work): mixed => $work());
        $source = $this->createStub(Source::class);
        $source->method('read')->willReturnCallback(static function (): iterable {
            yield ['entity_type' => 'product', 'entity_id' => 42, 'request_path' => 'boots.html'];
        });
        $lock = $this->createStub(LockManagerInterface::class);
        $lock->method('lock')->willReturn(true);
        $entities = $this->createMock(Entities::class);
        $entities->method('load')->willReturn($product);
        $entities->method('image')->willReturnCallback(static function () use (&$states): array {
            return ['id' => 8, 'label' => $states[8]['value']];
        });
        $entities->method('gallery')->willReturnCallback(static function () use (&$states): array {
            return [
                8 => ['file' => '/base.jpg', 'label' => $states[8]['value'], 'position' => 1, 'roles' => ['image']],
                9 => ['file' => '/side.jpg', 'label' => $states[9]['value'], 'position' => 2, 'roles' => []],
                10 => ['file' => '/sole.jpg', 'label' => $states[10]['value'], 'position' => 3, 'roles' => ['thumbnail']],
            ];
        });
        $entities->method('snapshot')->willReturnCallback(static function ($entity, $type, $field) use (&$states): ?array {
            return $field === 'alt' ? $states[8] : null;
        });
        $entities->method('gallerySnapshot')->willReturnCallback(
            static function ($product, $id, $file, $storeId, $lock = false) use (&$states, $failGalleryVerification): array {
                self::assertSame(3, $storeId);
                $state = $states[$id];
                if ($failGalleryVerification && $lock && $state['value'] === 'Storefront label 2') {
                    return ['value' => '', 'local' => false];
                }
                return $state;
            }
        );
        $entities->expects(self::exactly($baseWrites))->method('write')->willReturnCallback(
            static function ($entity, $type, $store, $target) use (&$states): void {
                $states[8] = $target['alt'];
            }
        );
        $entities->method('writeGalleryLabel')->willReturnCallback(static function ($product, $id, $storeId, $target) use (&$states): void {
            self::assertSame(3, $storeId);
            $states[$id] = $target;
        });
        $entities->method('transaction')->willReturnCallback(static function (callable $work) use (&$states): mixed {
            $before = $states;
            try {
                return $work();
            } catch (\Throwable $error) {
                $states = $before;
                throw $error;
            }
        });
        $conditions = new ProductConditions(
            $config, $this->createStub(Attributes::class), $this->createStub(Products::class),
            $this->createStub(CatalogConfig::class)
        );
        $job = new Job(
            $config, $stores, $state, $source, new EntityData($config, $conditions), new Composer($config, new Rules($text), $text),
            $entities, $fields, $this->createStub(Paths::class), new Manifest(), $lock,
            $this->createStub(CacheInterface::class), $this->createStub(ManagerInterface::class), new NullLogger(),
            $this->createStub(WriteMetadata::class)
        );
        return [$job, $store];
    }
}
