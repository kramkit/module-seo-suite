<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Audit;

use Generator;
use KramKit\SeoSuite\Model\Audit\Editor;
use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Audit\WriteMetadata;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\TestCase;

final class EditorTest extends TestCase
{
    public function testAppliesOnlyPreviewedFields(): void
    {
        $store = $this->store();
        $source = $this->createMock(Source::class);
        $source->expects(self::exactly(2))->method('read')
            ->willReturnCallback(function (StoreInterface $scope, ?string $type, array $ids, bool $visibleOnly): Generator {
                self::assertSame(2, $scope->getId());
                self::assertSame('category', $type);
                self::assertSame([3], $ids);
                self::assertFalse($visibleOnly);
                yield $this->category();
            });
        $writer = $this->createMock(WriteMetadata::class);
        $writer->expects(self::once())->method('transaction')->willReturnCallback(static fn (callable $write) => $write());
        $writer->expects(self::once())->method('write')->with('category', 3, 2, ['meta_title' => 'Updated']);
        $writer->expects(self::once())->method('refresh')->willReturn(true);
        $editor = new Editor($source, $writer);

        $changes = $editor->preview($store, ['category-3'], ['category-3' => [
            'meta_title' => ' Updated ', 'meta_description' => '', 'meta_keywords' => 'catalogue',
        ]]);

        self::assertSame(['meta_title' => 'Existing'], $changes[0]['before']);
        self::assertSame(['saved' => 1, 'refreshed' => true], $editor->apply($store, $changes));
    }

    public function testStaleMetadataIsRejectedBeforeWriting(): void
    {
        $store = $this->store();
        $source = $this->createMock(Source::class);
        $source->expects(self::once())->method('read')->with($store, 'category', [3], false, true)
            ->willReturnCallback(function (): Generator {
                yield $this->category();
            });
        $writer = $this->createMock(WriteMetadata::class);
        $writer->expects(self::once())->method('transaction')->willReturnCallback(static fn (callable $write) => $write());
        $writer->expects(self::never())->method('write');
        $writer->expects(self::never())->method('refresh');
        $editor = new Editor($source, $writer);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('changed after preview');
        $editor->apply($store, [[
            'entity_type' => 'category', 'entity_id' => 3, 'shared' => false,
            'before' => ['meta_title' => 'Previous title'], 'after' => ['meta_title' => 'Updated'],
        ]]);
    }

    private function store(): StoreInterface
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        return $store;
    }

    private function category(): array
    {
        return [
            'entity_type' => 'category', 'entity_id' => 3, 'name' => 'Shoes',
            'meta_title' => 'Existing', 'meta_description' => null, 'meta_keywords' => 'catalogue',
        ];
    }
}
