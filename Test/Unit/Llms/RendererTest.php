<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Llms;

use KramKit\SeoSuite\Model\Llms\Renderer;
use PHPUnit\Framework\TestCase;

final class RendererTest extends TestCase
{
    public function testRemovesDirectivesAndUnsafeMarkupAndDeduplicatesLinks(): void
    {
        $sections = [
            'products' => [[
                'title' => 'Café tee [2]',
                'url' => 'https://example.org/gb/shirt.html',
                'summary' => '<script>bad</script>Café {{block forbidden}} <b>&amp; supplies</b>',
                'SKU' => 'shirt-2',
                'Price from' => 'GBP 75.00',
            ]],
            'links' => [
                ['title' => 'Duplicate', 'url' => 'https://example.org/gb/shirt.html'],
                ['title' => 'Unsafe', 'url' => 'javascript:alert(1)'],
                ['title' => 'Inject', 'url' => 'https://example.org/a>'],
            ],
        ];
        $renderer = new Renderer();
        $short = $renderer->render($sections, 'Store', 'Introduction', '', '', false);
        self::assertStringContainsString('Café tee \\[2\\]', $short);
        self::assertStringContainsString('Café & supplies', $short);
        self::assertStringNotContainsString('forbidden', $short);
        self::assertStringNotContainsString('bad', $short);
        self::assertStringNotContainsString('Price from', $short);
        self::assertStringNotContainsString('Duplicate', $short);
        self::assertStringNotContainsString('Unsafe', $short);
        self::assertStringNotContainsString('Inject', $short);

        $full = $renderer->render($sections, 'Store', '', '', '', true);
        self::assertStringContainsString('SKU — shirt-2', $full);
        self::assertStringContainsString('Price from — GBP 75.00', $full);
    }
}
