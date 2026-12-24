<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Sitemap;

use KramKit\SeoSuite\Model\Sitemap\EntityIds;
use KramKit\SeoSuite\Model\Sitemap\Paths;
use PHPUnit\Framework\TestCase;

final class PathsTest extends TestCase
{
    public function testNormalizesPathsWithoutCollapsingValidDifferences(): void
    {
        $values = "\r\n /sale.html\n/sale.html\rSale.html\n/sale.html/\n/\n/%c3%a9\n/Café";
        self::assertSame(
            ['sale.html', 'Sale.html', 'sale.html/', '', '%C3%A9', 'Café'],
            array_values(Paths::parse($values))
        );
    }

    public function testRejectsExternalAndAmbiguousPathsWithLineNumbers(): void
    {
        $values = "\n/ok\n//example.org\nhttps://example.org\n/search?q=a\n/ok#bad\n"
            . "/%2e%2E/foo\n/%252Fhost\n/abc%2fdef\n/abc%5Cdef\n/abc%00\n/a/./b\n/a%zz\n/foo*\n/a\\b";
        self::assertSame(range(3, 15), Paths::invalidLines($values));
        self::assertSame(['ok' => 'ok'], Paths::parse($values));
    }

    public function testIdListsOnlyAcceptPositiveIntegers(): void
    {
        self::assertSame([12, 5], EntityIds::parse("12, 5\n12\n0,-2,all"));
        self::assertSame(['0', '-2', 'all'], EntityIds::invalidValues("12, 5\n12\n0,-2,all"));
    }
}
