<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Sitemap;

use KramKit\SeoSuite\Model\Sitemap\XmlDocumentValidator;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class XmlDocumentValidatorTest extends TestCase
{
    public function testAcceptsAStoreScopedHomeAndProductWithExtensions(): void
    {
        $xml = '<?xml version="1.0"?>'
            . '<?xml-stylesheet type="text/xsl" href="sitemap.xsl"?>'
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'
            . '<url><loc>https://shop.example/gb</loc></url>'
            . '<url><loc>https://shop.example/gb/product.html</loc>'
            . '<xhtml:link rel="alternate" hreflang="en" href="https://shop.example/en/product.html"/></url></urlset>';
        self::assertSame(2, $this->validate($xml));
    }

    #[DataProvider('badDocuments')]
    public function testRejectsInvalidDocuments(string $xml): void
    {
        $this->expectException(LocalizedException::class);
        $this->validate($xml);
    }

    public static function badDocuments(): iterable
    {
        $root = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        yield 'empty map' => [$root . '</urlset>'];
        yield 'bad namespace' => ['<urlset><url><loc>https://shop.example/gb</loc></url></urlset>'];
        yield 'out of store scope' => [$root . '<url><loc>https://shop.example/uk2/</loc></url></urlset>'];
        yield 'other host' => [$root . '<url><loc>https://foreign.example/gb</loc></url></urlset>'];
        yield 'absent location' => [$root . '<url><lastmod>2026-01-01</lastmod></url></urlset>'];
        yield 'malformed' => [$root . '<url><loc>https://shop.example/gb</loc></url>'];
        yield 'DTD' => ['<!DOCTYPE urlset [<!ENTITY x "https://shop.example/gb">]>'
            . $root . '<url><loc>&x;</loc></url></urlset>'];
    }

    private function validate(string $xml): int
    {
        $file = tmpfile();
        try {
            fwrite($file, $xml);
            return (new XmlDocumentValidator())->validate($file, 'https://shop.example/gb/');
        } finally {
            fclose($file);
        }
    }
}
