<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Llms;

use KramKit\SeoSuite\Model\Llms\SnapshotStorage;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use PHPUnit\Framework\TestCase;

final class SnapshotStorageTest extends TestCase
{
    public function testWritesACompleteSnapshotBeforeReplacingTarget(): void
    {
        $write = $this->createMock(WriteInterface::class);
        $read = $this->createMock(ReadInterface::class);
        $filesystem = $this->createStub(Filesystem::class);
        $data = '';
        $temporary = '';
        $storePath = 'kramkit_seo/llms/store-5.json';

        $write->expects(self::once())->method('writeFile')
            ->willReturnCallback(static function (string $path, string $content) use (&$data, &$temporary): int {
                self::assertMatchesRegularExpression('~^kramkit_seo/llms/store-5\.json\.[a-f0-9]{24}\.tmp$~', $path);
                $data = $content;
                $temporary = $path;
                return strlen($content);
            });
        $write->expects(self::once())->method('renameFile')
            ->willReturnCallback(static function (string $from, string $to) use (&$temporary, $storePath): bool {
                self::assertSame($temporary, $from);
                self::assertSame($storePath, $to);
                return true;
            });
        $write->method('isFile')->willReturn(false);
        $read->expects(self::once())->method('isFile')->with($storePath)->willReturn(true);
        $read->expects(self::once())->method('readFile')->with($storePath)
            ->willReturnCallback(static function () use (&$data): string {
                return $data;
            });
        $filesystem->method('getDirectoryWrite')->willReturn($write);
        $filesystem->method('getDirectoryRead')->willReturn($read);

        $storage = new SnapshotStorage($filesystem);
        $documents = ['llms.txt' => "Café shop\n", 'llms-full.txt' => "Product data\n"];
        $storage->save(5, 100, 'fingerprint', $documents);
        self::assertSame($documents, $storage->get(5)['documents']);
    }
}
