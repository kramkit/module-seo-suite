<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Llms;

use KramKit\SeoSuite\Controller\Document\Index;
use KramKit\SeoSuite\Model\Llms\Inspection;
use KramKit\SeoSuite\Model\Llms\PublicationStorage;
use PHPUnit\Framework\TestCase;

final class PublicationTest extends TestCase
{
    public function testBinaryChunksReassembleWithoutTruncatingMultibyteText(): void
    {
        $text = str_repeat('x', 59999) . str_repeat('é', 30002);
        $chunks = iterator_to_array(PublicationStorage::chunks($text));
        self::assertSame([60000, 60000, 3], array_map('strlen', $chunks));
        self::assertSame($text, implode('', $chunks));
        self::assertSame([''], iterator_to_array(PublicationStorage::chunks('')));
    }

    public function testLineDifferencesAndNegotiation(): void
    {
        $diff = Inspection::difference("a\nb\n", "a\nc\nc\n");
        self::assertSame(['c'], $diff['new_lines']);
        self::assertSame(['b'], $diff['old_lines']);
        self::assertTrue(Index::acceptsGzip('br, GZIP;q=0.2'));
        self::assertFalse(Index::acceptsGzip('gzip;q=0.000, br'));
        self::assertFalse(Index::acceptsGzip('xgzip'));
    }
}
