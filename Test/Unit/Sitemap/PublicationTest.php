<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Sitemap;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Sitemap\Publication;
use KramKit\SeoSuite\Model\Sitemap\RichXml;
use KramKit\SeoSuite\Model\Sitemap\Stylesheet;
use KramKit\SeoSuite\Model\Sitemap\XmlDocumentValidator;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface as Directory;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Filesystem\File\ReadInterface as ReadFile;
use Magento\Framework\Filesystem\File\WriteInterface as File;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\RemoteStorage\Model\Config as RemoteStorage;
use Magento\Store\Model\Store;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PublicationTest extends TestCase
{
    public function testValidatesBeforeMovingPrivateStagingToRemoteMedia(): void
    {
        $xml = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . '<url><loc>https://example.org/gb/product.html</loc></url></urlset>';
        $local = $this->createMock(Filesystem::class);
        $staging = $this->createMock(Directory::class);
        $destination = $this->createStub(Directory::class);
        $remote = $this->createMock(Filesystem::class);
        $file = $this->createMock(File::class);
        $file->expects(self::once())->method('write')->with($xml)->willReturn(strlen($xml));
        $file->expects(self::once())->method('close')->willReturn(true);
        $local->expects(self::once())->method('getDirectoryWrite')->with(DirectoryList::SYS_TMP, DriverPool::FILE)
            ->willReturn($staging);
        $remote->expects(self::once())->method('getDirectoryWrite')->with(DirectoryList::MEDIA)->willReturn($destination);
        $staging->expects(self::once())->method('openFile')->with(self::matchesRegularExpression('/^sitemap-[a-f0-9]{24}\.tmp$/'), 'w')
            ->willReturn($file);
        $staging->expects(self::once())->method('renameFile')->with(
            self::matchesRegularExpression('/^sitemap-[a-f0-9]{24}\.tmp$/'),
            'sitemap/kramkit/rich-3.xml',
            $destination
        )->willReturn(true);

        $publication = $this->publication($local, $remote, $xml, true);
        self::assertSame('https://media.example.org/sitemap/kramkit/rich-3.xml', $publication->publish($this->store(), true));
    }

    public function testMalformedExportDoesNotStageReplacement(): void
    {
        $local = $this->createMock(Filesystem::class);
        $local->expects(self::once())->method('getDirectoryWrite')->with(DirectoryList::MEDIA, DriverPool::FILE)
            ->willReturn($this->createStub(Directory::class));
        $remote = $this->createMock(Filesystem::class);
        $remote->expects(self::never())->method('getDirectoryWrite');
        $publication = $this->publication($local, $remote, '<urlset>', false);

        $this->expectException(LocalizedException::class);
        $publication->publish($this->store(), true);
    }

    #[DataProvider('partRuns')]
    public function testIndexIsPublishedLastAndFailurePreservesLiveFile(bool $succeeds): void
    {
        $base = 'https://example.org/gb/';
        $path = 'sitemap/kramkit/rich-3.xml';
        $old = $this->urlset($base . 'old');
        $files = [$path => $old];
        $order = [];
        $staged = '';
        $local = $this->createStub(Filesystem::class);
        $remote = $this->createStub(Filesystem::class);
        $staging = $this->createStub(Directory::class);
        $destination = $this->createStub(Directory::class);
        $destination->method('read')->willReturn([$path]);
        $destination->method('isFile')->willReturnCallback(static function (string $name) use (&$files): bool {
            return isset($files[$name]);
        });
        $destination->method('delete')->willReturnCallback(static function (string $name) use (&$files): bool {
            unset($files[$name]);
            return true;
        });
        $destination->method('openFile')->willReturnCallback(function (string $name) use (&$files): ReadFile {
            $file = $this->createStub(ReadFile::class);
            $remaining = $files[$name];
            $file->method('eof')->willReturnCallback(static function () use (&$remaining): bool {
                return $remaining === '';
            });
            $file->method('read')->willReturnCallback(static function () use (&$remaining): string {
                $read = $remaining;
                $remaining = '';
                return $read;
            });
            return $file;
        });
        $local->method('getDirectoryWrite')->willReturn($staging);
        $remote->method('getDirectoryWrite')->willReturn($destination);
        $staging->method('openFile')->willReturnCallback(function () use (&$staged): File {
            $staged = '';
            $file = $this->createStub(File::class);
            $file->method('write')->willReturnCallback(static function (string $chunk) use (&$staged): int {
                $staged .= $chunk;
                return strlen($chunk);
            });
            $file->method('close')->willReturn(true);
            return $file;
        });
        $staging->method('renameFile')->willReturnCallback(static function ($src, string $target) use (&$files, &$order, &$staged): bool {
            $files[$target] = $staged;
            $order[] = $target;
            return true;
        });

        $parts = [$this->urlset($base . 'first'), $this->urlset($base . 'second')];
        if (!$succeeds) {
            $parts[] = '<malformed>';
        }
        $publication = $this->publication($local, $remote, $parts, true);
        $store = $this->store();
        if (!$succeeds) {
            try {
                $publication->publish($store, true);
                self::fail('An invalid part was published.');
            } catch (LocalizedException) {
                self::assertSame([$path => $old], $files);
                self::assertCount(2, $order);
            }
            return;
        }

        $url = 'https://media.example.org/' . $path;
        self::assertSame($url, $publication->publish($store, true));
        self::assertSame($path, $order[2]);
        self::assertCount(3, $order);
        self::assertStringContainsString('https://media.example.org/' . $order[0], $files[$path]);
        self::assertStringContainsString('https://media.example.org/' . $order[1], $files[$path]);
        self::assertSame(['url' => $url, 'urls' => 2], $publication->validatePublished($store));
    }

    public static function partRuns(): iterable
    {
        yield 'valid multipart export' => [true];
        yield 'invalid final part' => [false];
    }

    private function urlset(string $location): string
    {
        return '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>' . $location . '</loc></url></urlset>';
    }

    private function publication(Filesystem $local, Filesystem $remote, string|array $xml, bool $remoteEnabled): Publication
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => $path !== 'kramkit_seo/sitemap/xml_rich_remote' || $remoteEnabled
        );
        $scope->method('getValue')->willReturn('');
        $storage = $this->createStub(RemoteStorage::class);
        $storage->method('isEnabled')->willReturn($remoteEnabled);
        $exporter = $this->createMock(RichXml::class);
        $exporter->expects(self::once())->method('parts')
            ->willReturnCallback(static function () use ($xml): \Generator {
                foreach ((array) $xml as $part) {
                    $stream = tmpfile();
                    try {
                        fwrite($stream, $part);
                        yield $stream;
                    } finally {
                        fclose($stream);
                    }
                }
            });
        $locks = $this->createMock(LockManagerInterface::class);
        $locks->expects(self::once())->method('lock')->with('kramkit_seo_rich_sitemap_3', 0)->willReturn(true);
        $locks->expects(self::once())->method('unlock')->with('kramkit_seo_rich_sitemap_3')->willReturn(true);

        return new Publication(
            new Config($scope),
            $exporter,
            new XmlDocumentValidator(),
            $this->createStub(Stylesheet::class),
            $locks,
            $local,
            $storage,
            $remote,
            new NullLogger()
        );
    }

    private function store(): Store
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(3);
        $store->method('isActive')->willReturn(true);
        $store->method('getBaseUrl')->willReturnCallback(static fn (string $type): string => match ($type) {
            UrlInterface::URL_TYPE_MEDIA => 'https://media.example.org/',
            UrlInterface::URL_TYPE_LINK => 'https://example.org/gb/',
        });
        return $store;
    }
}
