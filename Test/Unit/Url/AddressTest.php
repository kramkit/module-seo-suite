<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Url;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Url\Address;
use KramKit\SeoSuite\Model\Url\CmsHierarchy;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

final class AddressTest extends TestCase
{
    public function testDepthAndLengthAreIndependent(): void
    {
        $paths = ['very-long-manufacturer/boots', 'a/b/c', 'short'];
        self::assertSame($paths[0], Address::choose($paths, 'longest'));
        self::assertSame($paths[1], Address::choose($paths, 'deepest'));
        self::assertSame($paths[2], Address::choose($paths, 'shallowest'));
        self::assertNull(Address::choose([], 'shortest'));
        self::assertSame('a/c', CmsHierarchy::preferred(['a/c', 'a/b', 'd/e/f'], 'shortest'));
        self::assertSame('d/e/f', CmsHierarchy::preferred(['a/c', 'a/b', 'd/e/f'], 'longest'));
    }

    public function testDirectorySlashPreservesQueryAndExternalAddress(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(
            static fn($key) => $key === 'kramkit_seo/address/home' ? 'remove' : 'directory'
        );
        $config = new Config($scope);
        $base = 'https://store.test/en/';
        $format = static fn($url) => Address::normalize($url, $base, $config, 3);
        self::assertSame($base . 'page/?p=2#top', $format($base . 'page?p=2#top'));
        self::assertSame('/file.html', $format('/file.html/'));
        self::assertSame('https://store.test/en', $format($base));
        self::assertSame('https://store.test/de/page', $format('https://store.test/de/page'));
        self::assertSame('//other.test/page', $format('//other.test/page'));
    }
}
