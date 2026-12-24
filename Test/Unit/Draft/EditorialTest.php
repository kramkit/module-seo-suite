<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Draft;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Draft\Editorial;
use KramKit\SeoSuite\Model\Draft\Prompt;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EditorialTest extends TestCase
{
    public function testUsesStoreEntityOperationAndFieldWithExistingDefaults(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(
            static function (string $path, string $scopeType, int $store): string {
                self::assertSame(ScopeInterface::SCOPE_STORE, $scopeType);
                return match ($path) {
                    'kramkit_seo/draft/editorial' => $store === 1
                        ? '{"product":{"generate":{"meta_title":{"guidance":"Concise","max_length":60,"variants":2}},'
                            . '"improve":{"meta_title":{"variants":4}}},'
                            . '"category":{"improve":{"description":{"guidance":"","max_length":800}}}}'
                        : '',
                    'kramkit_seo/draft/guidance' => 'Store ' . $store,
                    'kramkit_seo/draft/variants' => '3',
                };
            }
        );
        $config = new Config($scope);
        $editorial = new Editorial();

        self::assertEquals([
            'guidance' => 'Concise', 'max_length' => 60, 'variants' => 2,
        ], $editorial->settings($config, 1, 'product', 'generate', 'meta_title'));
        self::assertEquals([
            'guidance' => 'Store 1', 'max_length' => 255, 'variants' => 4,
        ], $editorial->settings($config, 1, 'product', 'improve', 'meta_title'));
        self::assertEquals([
            'guidance' => '', 'max_length' => 800, 'variants' => 3,
        ], $editorial->settings($config, 1, 'category', 'improve', 'description'));
        self::assertEquals([
            'guidance' => 'Store 2', 'max_length' => 255, 'variants' => 3,
        ], $editorial->settings($config, 2, 'product', 'generate', 'meta_title'));
    }

    #[DataProvider('invalidSettings')]
    public function testRejectsInvalidAdminValues(string $json, string $messageFragment): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage($messageFragment);

        Editorial::parse($json);
    }

    public static function invalidSettings(): iterable
    {
        yield 'malformed' => ['{', 'Enter valid JSON'];
        yield 'list' => ['[]', 'at editorial'];
        yield 'unsupported type' => ['{"cms":{}}', 'at editorial'];
        yield 'unsupported operation' => ['{"product":{"review":{}}}', 'at product'];
        yield 'unsupported field' => ['{"category":{"improve":{"short_description":{}}}}', 'at category.improve'];
        yield 'unsupported option' => ['{"product":{"generate":{"meta_title":{"temperature":1}}}}', 'at product.generate.meta_title'];
        yield 'guidance must be text' => ['{"product":{"generate":{"meta_title":{"guidance":4}}}}', 'up to 2500 characters'];
        yield 'too much guidance' => [
            '{"product":{"generate":{"meta_title":{"guidance":"' . str_repeat('é', 2501) . '"}}}}',
            'up to 2500 characters',
        ];
        yield 'over the field limit' => ['{"product":{"generate":{"meta_title":{"max_length":256}}}}', 'from 1 to 255'];
        yield 'zero length' => ['{"product":{"generate":{"meta_title":{"max_length":0}}}}', 'from 1 to 255'];
        yield 'too many variations' => ['{"product":{"generate":{"meta_title":{"variants":6}}}}', 'from 1 to 5'];
        yield 'numeric string' => ['{"product":{"generate":{"meta_title":{"variants":"2"}}}}', 'from 1 to 5'];
    }

    public function testUsesTheSameLengthInThePromptAndTheResponseFilter(): void
    {
        $prompt = new Prompt();
        $request = $prompt->build(
            ['entity_type' => 'product', 'field' => 'meta_title', 'operation' => 'generate'],
            ['name' => 'Café'],
            'en_GB',
            'Describe the material',
            2,
            8
        );

        self::assertStringContainsString('Maximum 8 characters', $request);
        self::assertStringContainsString('exactly 2 distinct options', $request);
        self::assertStringContainsString('Describe the material', $request);
        self::assertSame(
            ['Café'],
            $prompt->options('["Café","Leather boots","Other styles"]', 'meta_title', 2, 8)
        );

        $this->expectException(\UnexpectedValueException::class);
        $prompt->options(json_encode([str_repeat('é', 256)], JSON_THROW_ON_ERROR), 'meta_title', 1, 300);
    }
}
