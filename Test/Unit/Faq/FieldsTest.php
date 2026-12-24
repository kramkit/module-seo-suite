<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Faq;

use KramKit\SeoSuite\Model\Faq\Fields;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FieldsTest extends TestCase
{
    public function testAssignmentsSupportEntitiesAndExactPagePaths(): void
    {
        self::assertSame([
            ['target_type' => 'product', 'target_value' => '7'],
            ['target_type' => 'category', 'target_value' => '3'],
            ['target_type' => 'cms', 'target_value' => '2'],
            ['target_type' => 'path', 'target_value' => '/checkout/cart'],
        ], Fields::targets("product:7\ncategory:3\ncms:2\npath:/checkout/cart/\nproduct:7"));
    }

    #[DataProvider('unsafeTargets')]
    public function testRejectsInvalidContextPaths(string $value): void
    {
        $this->expectException(LocalizedException::class);
        Fields::targets($value);
    }

    public static function unsafeTargets(): array
    {
        return [
            ['path:'],
            ['path://'],
            ['path://example.test'],
            ['path:https://example.test'],
            ['path:/faq?foo=1'],
            ['path:/faq/../checkout'],
            ['product:0'],
        ];
    }

    public function testItemsKeepMultipleAnswersAndIndependentVisibility(): void
    {
        self::assertSame([
            ['question_id' => 6, 'answer_id' => 9, 'sort_order' => 3, 'is_active' => 0],
            ['question_id' => 6, 'answer_id' => 10, 'sort_order' => 0, 'is_active' => 1],
        ], Fields::items("6:9:30:1\n6:10\n6:9:3:0"));
    }

    public function testTranslationKeysAndUnicodePlainText(): void
    {
        self::assertSame([1 => 'Step one', 7 => "Café step\ntwo"], Fields::translations(
            '{"1":" Step one ","7":"Café step\r\ntwo"}',
            15
        ));
        self::assertSame('5 < 10', Fields::plain('5 < 10', 6));

        $this->expectException(LocalizedException::class);
        Fields::translations('{"0":"Default is edited separately"}', 255);
    }

    public function testPerStoreFormRetainsUnicodeAndClearsOnlyBlankValues(): void
    {
        $json = Fields::fromForm([1 => ' ', 3 => 'Tamaño', 9 => '0'], '3');
        self::assertSame([3 => 'Tamaño', 9 => '0'], Fields::translations($json, 255));
        self::assertSame('{}', Fields::fromForm([4 => ''], '1'));
    }

    public function testTruncatedStoreFormIsRejected(): void
    {
        $this->expectException(\Magento\Framework\Exception\LocalizedException::class);
        Fields::fromForm([1 => 'Fresh'], '2');
    }
}
