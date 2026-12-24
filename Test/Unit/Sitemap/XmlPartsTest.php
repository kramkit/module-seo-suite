<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Sitemap;

use KramKit\SeoSuite\Model\Sitemap\XmlDocumentValidator;
use KramKit\SeoSuite\Model\Sitemap\XmlParts;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

final class XmlPartsTest extends TestCase
{
    private const ONE = '<url><loc>https://shop.example/gb/one</loc></url>';
    private const TWO = '<url><loc>https://shop.example/gb/two</loc></url>';

    public function testSplitsOnlyWhenEntryCountPassesLimit(): void
    {
        self::assertCount(1, $this->xml([self::ONE, self::TWO], 2, 1000));
        [$first, $second] = $this->xml([self::ONE, self::TWO], 1, 1000);
        self::assertStringContainsString(self::ONE, $first);
        self::assertStringNotContainsString(self::TWO, $first);
        self::assertStringContainsString(self::TWO, $second);
    }

    public function testAccountsForHeadersAndClosingTagInByteLimit(): void
    {
        [$single] = $this->xml([self::ONE, self::TWO], 2, 1000);
        $length = strlen($single);
        self::assertCount(1, $this->xml([self::ONE, self::TWO], 2, $length));
        self::assertCount(2, $this->xml([self::ONE, self::TWO], 2, $length - 1));
    }

    public function testAnUnrepresentableEntryFails(): void
    {
        $this->expectException(LocalizedException::class);
        $this->xml([self::ONE], 1, 40);
    }

    public function testReadsOnlyOwnedPartsFromIndex(): void
    {
        $url = 'https://media.example/sitemap/kramkit/rich-3.xml';
        $prefix = substr($url, 0, -4) . '-1798000000-0123456789abcdef-';

        $stream = tmpfile();
        try {
            XmlParts::index([$prefix . '1.xml', $prefix . '2.xml'], null, $stream);
            self::assertSame(
                ['rich-3-1798000000-0123456789abcdef-1.xml', 'rich-3-1798000000-0123456789abcdef-2.xml'],
                (new XmlDocumentValidator())->indexParts($stream, $url)
            );
        } finally {
            fclose($stream);
        }
    }

    public function testRejectsForeignOrRepeatedPartLocations(): void
    {
        $url = 'https://media.example/sitemap/kramkit/rich-3.xml';
        $part = substr($url, 0, -4) . '-1798000000-0123456789abcdef-1.xml';
        $validator = new XmlDocumentValidator();
        foreach ([[$part, $part], [str_replace('media.example', 'outside.example', $part)]] as $locations) {
            $stream = tmpfile();
            try {
                XmlParts::index($locations, null, $stream);
                $validator->indexParts($stream, $url);
                self::fail('An invalid part location was accepted.');
            } catch (LocalizedException $error) {
                self::assertStringContainsString('invalid part URL', $error->getMessage());
            } finally {
                fclose($stream);
            }
        }
    }

    private function xml(array $entries, int $maxUrls, int $maxBytes): array
    {
        $result = [];
        foreach (XmlParts::split($entries, 'type="text/xsl" href="style.xsl"', $maxUrls, $maxBytes) as $part) {
            rewind($part);
            $result[] = stream_get_contents($part);
            self::assertLessThanOrEqual($maxBytes, strlen(end($result)));
            self::assertGreaterThan(0, (new XmlDocumentValidator())->validate($part, 'https://shop.example/gb/'));
        }
        return $result;
    }
}
