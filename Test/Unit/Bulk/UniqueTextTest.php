<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Bulk;

use KramKit\SeoSuite\Model\Bulk\UniqueText;
use PHPUnit\Framework\TestCase;

final class UniqueTextTest extends TestCase
{
    public function testNameAndCollisionFallbacks(): void
    {
        $seen = [];
        $result = UniqueText::propose('Shoes', 'Blue', 'sku-4', 60, 'name', function ($value) use (&$seen) {
            $seen[] = $value;
            return count($seen) === 3;
        });
        self::assertSame(['Shoes | Blue', 'Shoes | sku-4', 'Shoes | sku-4 1'], $seen);
        self::assertSame('Shoes | sku-4 1', $result);
        self::assertSame('Blue Shoes | sku-4', UniqueText::propose('Blue Shoes', 'Blue', 'sku-4', 60, 'name', fn () => true));
        self::assertSame('Shoes | sku-4', UniqueText::propose('Shoes', 'Blue', 'sku-4', 60, 'identifier', fn () => true));
    }

    public function testUnicodeTruncationAndUnsafeInput(): void
    {
        $value = UniqueText::propose('<b>Éléphant</b> {{block}}', '東京', 'p4', 12, 'name', fn () => true);
        self::assertSame('Éléphan | 東京', $value);
        self::assertSame(12, mb_strlen($value));
        self::assertNull(UniqueText::propose('Hello', 'Name', 'identifier', 3, 'name', fn () => true));
        self::assertNull(UniqueText::propose('Hello', 'Name', 'ID', 30, 'unknown', fn () => true));
        self::assertNull(UniqueText::propose('{{block}}', 'Name', 'ID', 30, 'name', fn () => true));
    }
}
