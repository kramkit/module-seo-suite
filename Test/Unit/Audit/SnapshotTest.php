<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Audit;

use Generator;
use KramKit\SeoSuite\Model\Audit\Inspection;
use KramKit\SeoSuite\Model\Audit\Limits;
use KramKit\SeoSuite\Model\Audit\Snapshot;
use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\TestCase;

final class SnapshotTest extends TestCase
{
    public function testCountsAllVisiblePagesWithDuplicatesAcrossTypesAndFields(): void
    {
        $rows = (static function (): Generator {
            for ($id = 1; $id <= 104; ++$id) {
                yield ['entity_type' => 'product', 'entity_id' => $id, 'name' => 'Product ' . $id];
            }
            $metadata = [
                'name' => 'Shared page name',
                'meta_title' => 'Shared search title across pages',
            ];
            yield ['entity_type' => 'product', 'entity_id' => 105] + $metadata;
            yield ['entity_type' => 'category', 'entity_id' => 1] + $metadata;
            yield ['entity_type' => 'cms', 'entity_id' => 1, 'meta_description' => ''] + $metadata;
            yield ['entity_type' => 'cms', 'entity_id' => 2, 'name' => 'A unique CMS page'];
        })();

        $result = $this->summary($rows);

        self::assertSame(108, $result['count']);
        self::assertSame(3, $result['affected']);
        self::assertSame(['missing' => 1, 'too_short' => 0, 'too_long' => 0, 'duplicate' => 3], $result['issues']);
        self::assertSame([
            'product' => ['checked' => 105, 'affected' => 1],
            'category' => ['checked' => 1, 'affected' => 1],
            'cms' => ['checked' => 2, 'affected' => 1],
        ], $result['types']);
    }

    public function testEmptyStoreViewHasNoFindings(): void
    {
        $empty = $this->summary((static function (): Generator {
            yield from [];
        })());

        self::assertSame(0, $empty['count']);
        self::assertSame(0, $empty['affected']);
        self::assertSame(0, array_sum($empty['issues']));
    }

    private function summary(Generator $rows): array
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(false);
        $source = $this->createMock(Source::class);
        $source->expects(self::once())->method('read')->with($store)
            ->willReturnCallback(static function (
                StoreInterface $view,
                ?string $type = null,
                array $ids = [],
                bool $visibleOnly = true
            ) use ($rows): Generator {
                self::assertNull($type);
                self::assertSame([], $ids);
                self::assertTrue($visibleOnly);
                return $rows;
            });
        return (new Snapshot($source, new Inspection(new Limits(new Config($scope)))))->forStore($store);
    }
}
