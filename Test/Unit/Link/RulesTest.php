<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Link;

use KramKit\SeoSuite\Model\Link\HtmlLinker;
use KramKit\SeoSuite\Model\Link\RuleCsv;
use KramKit\SeoSuite\Model\Link\RuleParser;
use KramKit\SeoSuite\Model\Link\StorePath;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase
{
    public function testSimpleRedirectsAndStoreBase(): void
    {
        $paths = new StorePath();
        $rules = new RuleParser($paths);
        self::assertSame(
            ['/Old' => ['target' => '/new/', 'status' => 301], '/new/' => ['target' => '/end', 'status' => 302]],
            $rules->parseRedirects("/Old | /new/ | 301\r\n\r\n/new/ | /end | 302 ")
        );
        self::assertSame('/shop/index.php/gb/new', $paths->href('https://example.test/shop/index.php/gb/', '/new'));
        self::assertNull($paths->href('https://example.test//host/', '/new'));
    }

    #[DataProvider('invalidRedirects')]
    public function testRejectsInvalidRedirects(string $text): void
    {
        $this->expectException(LocalizedException::class);
        (new RuleParser(new StorePath()))->parseRedirects($text);
    }

    public static function invalidRedirects(): iterable
    {
        yield [' /old | https://example.com/new | 301'];
        yield ['/old | //example.com | 301'];
        yield ['/old | /%2Fexternal | 301'];
        yield ['/old | /%252fexternal | 301'];
        yield ['/old | /%5cexternal | 301'];
        yield ['/old | /new%0Aheader | 301'];
        yield ['/old | /foo/%2e%2e/bar | 301'];
        yield ['/checkout/cart | /elsewhere | 301'];
        yield ['/old | /%63heckout/cart | 301'];
        yield ['/old | /new | 307'];
        yield ['/old?x=1 | /new | 301'];
        yield ['/old | /new#top | 301'];
        yield ["/old | /new | 301\n/old | /other | 302"];
        yield ["/old | /new | 301\n/new | /old | 302"];
        yield ['/old | /old/ | 301'];
        yield ['/old | /%6Fld | 302'];
    }

    public function testAdvancedRedirectPriorityAndCycle(): void
    {
        $parser = new RuleParser(new StorePath());
        $rules = $parser->parseAdvancedRedirects(
            "product:SKU | /products | 302 | 25 | | | 0\n/old | category:13 | 301 | 60 | 2026-01-01 | 2026-12-31 | 1"
        );
        self::assertSame('category:13', $rules[0]['target']);
        self::assertSame('2026-12-31', $rules[0]['until']);
        self::assertFalse($rules[1]['enabled']);
        $this->expectException(LocalizedException::class);
        $parser->parseAdvancedRedirects("/old | product:SKU | 301 | | | |\nproduct:SKU | /old | 302 | | | |");
    }

    public function testCsvRoundTripAndWindowSafety(): void
    {
        $parser = new RuleParser(new StorePath());
        $csv = new RuleCsv($parser);
        $text = '+café | cms:shipping | product:description | 99 | 2 | @name | _blank | nofollow | /sale';
        $stream = fopen('php://memory', 'r+b');
        try {
            $csv->write('advanced_keywords', $text, $stream);
            rewind($stream);
            self::assertStringContainsString("'@name", stream_get_contents($stream));
            rewind($stream);
            self::assertSame($text, $csv->read('advanced_keywords', $stream));
            self::assertSame('nofollow noopener', $parser->parseAdvancedKeywords($text)[0]['rel']);
        } finally {
            fclose($stream);
        }
    }

    public function testHtmlPreservesTagsUnicodeEntitiesAndProtectedText(): void
    {
        $html = "<DIV class='Café' data-name='a>b'><p>Supercafé. <em>CAFÉ</em> &amp; café.</p>"
            . '<a href="/existing">café</a><script>const text = "<p>Café</p>";</script>'
            . '<style>.café { color: red; }</style><!-- Café --><input value="café">'
            . '<svg><title>café</title><path d="M0 0"/></svg><pre>café</pre></DIV>';
        $linker = new HtmlLinker();
        $expected = str_replace('<em>CAFÉ</em>', '<em><a href="/boots">CAFÉ</a></em>', $html);
        self::assertSame($expected, $linker->link($html, [$this->rule('café', '/boots')], 1));
        self::assertSame(
            '<p><a href="/boots">Summer caf&#233;</a>. &pound; Summer café.</p>',
            $linker->link('<p>Summer caf&#233;. &pound; Summer café.</p>', [$this->rule('summer café', '/boots')], 1)
        );
    }

    public function testLinkPriorityAppliesAcrossTheFragment(): void
    {
        $html = '<p>backpack</p><p>Sneakers and sneakers.</p>';
        $rules = [$this->rule('sneakers', '/shoes', 2), $this->rule('backpack', '/bags')];
        self::assertSame(
            '<p>backpack</p><p><a href="/shoes">Sneakers</a> and <a href="/shoes">sneakers</a>.</p>',
            (new HtmlLinker())->link($html, $rules, 2)
        );
    }

    public function testVariantsAndConservativeMarkupFallback(): void
    {
        $linker = new HtmlLinker();
        $rule = $this->rule('outdoor+', '/travel') + ['expand' => true];
        self::assertSame('<p>outdoor <a href="/travel">outdoors</a></p>', $linker->link('<p>outdoor outdoors</p>', [$rule], 1));
        $unbalanced = '<div><p>outdoors</p><script>const text="outdoors";';
        self::assertSame($unbalanced, $linker->link($unbalanced, [$rule], 1));
        $split = '<p>summer <em>café</em></p><textarea>summer café</textarea><button>summer café</button>';
        self::assertSame($split, $linker->link($split, [$this->rule('summer café', '/boots')], 2));
    }

    private function rule(string $phrase, string $href, int $max = 1): array
    {
        return ['phrase' => $phrase, 'href' => $href, 'max' => $max, 'title' => '', 'target' => '', 'rel' => ''];
    }
}
