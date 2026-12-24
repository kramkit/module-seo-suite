<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Bulk;

use KramKit\SeoSuite\Model\Bulk\Fields;
use KramKit\SeoSuite\Model\Bulk\Selection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filter\TranslitUrl;
use PHPUnit\Framework\TestCase;

final class FieldsTest extends TestCase
{
    public function testMapsNativeStoreFieldsAndEncodesGeneratedBody(): void
    {
        $slug = $this->createStub(TranslitUrl::class);
        $slug->method('filter')->willReturn('cafe-shoes');
        $fields = new Fields($slug);

        self::assertSame('meta_keyword', $fields->code('product', 'keywords'));
        self::assertSame('kramkit_seo_heading', $fields->code('category', 'h1'));
        self::assertSame('content_heading', $fields->code('cms', 'h1'));
        self::assertNull($fields->code('home', 'url_key'));
        self::assertSame('cafe-shoes', $fields->value('product', 'url_key', 'Café Shoes'));
        self::assertSame('A &lt; B &amp; C', $fields->value('cms', 'body', 'A < B & C'));
        self::assertSame(255, mb_strlen($fields->value('product', 'title', str_repeat('é', 260))));
    }

    public function testSelectionRequiresPositiveNumericIdsAndProductAttributeSets(): void
    {
        $selection = new Selection();
        self::assertSame(
            ['type' => 'product', 'ids' => [2, 3], 'attribute_set' => 4],
            $selection->parse('product', '2, 3, 2', '4')
        );

        $this->expectException(LocalizedException::class);
        $selection->parse('category', null, '4');
    }
}
