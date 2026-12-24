<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Faq;

use KramKit\SeoSuite\Model\Faq\Questions;
use KramKit\SeoSuite\Plugin\FaqOutput;
use PHPUnit\Framework\TestCase;

final class FaqOutputTest extends TestCase
{
    public function testCachedAndInlineBlocksShareOneSafeScript(): void
    {
        $other = '<script type="application/ld+json">{"@type":"WebSite"}</script>';
        $first = FaqOutput::script(Questions::schema([['question' => 'Where?', 'answer' => 'Paris']]));
        $more = FaqOutput::script(['@id' => 'https://example.org/#faq'] + Questions::schema([
            ['question' => ' WHERE? ', 'answer' => 'Berlin'],
            ['question' => 'When?', 'answer' => '</script><img src=x>'],
        ]));
        $html = FaqOutput::combine($other . $first . '<p>Visible</p>' . $first . $more . 'End');
        self::assertStringStartsWith($other, $html);
        self::assertStringEndsWith('<p>Visible</p>End', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertSame(1, substr_count($html, 'data-kk-faq'));
        preg_match('~data-kk-faq="1">(.*?)</script>~s', $html, $matches);
        $node = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('https://example.org/#faq', $node['@id']);
        self::assertSame(['Where?', 'When?'], array_column($node['mainEntity'], 'name'));
        self::assertSame("Paris\n\nBerlin", $node['mainEntity'][0]['acceptedAnswer']['text']);
        self::assertSame($html, FaqOutput::combine($html));
    }

    public function testIncompleteFragmentIsLeftAlone(): void
    {
        $fragment = FaqOutput::script(Questions::schema([['question' => 'How?', 'answer' => 'By train']]));
        $html = $fragment . substr($fragment, 0, -3);
        self::assertSame($html, FaqOutput::combine($html));
        self::assertSame('', FaqOutput::script([]));
    }
}
