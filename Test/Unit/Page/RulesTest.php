<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Page;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase
{
    public function testConditionalTextAndFallbackKeepZero(): void
    {
        $text = new Text();
        $data = ['name' => '  Sneakers &amp; <strong>slip-ons</strong>', 'price' => 0];
        self::assertSame('Sneakers & slip-ons · 0', $text->render('{attr.label|name}[[ ({sku})]][[ · {price}]]', $data));
        self::assertSame('Sneakers', $text->render('{name}', $data, 8));
        self::assertSame('Hi', $text->render('{name}', ['name' => '<style>p{}</style>Hi<script>alert(1)</script>']));
        self::assertSame('', $text->render('{description}', ['description' => '{{widget type="private"}}']));
        $a = $text->render('((One||Two)) {name}', $data);
        self::assertContains($a, ['One Sneakers & slip-ons', 'Two Sneakers & slip-ons']);
        self::assertSame($a, $text->render('((One||Two)) {name}', $data));
    }

    public static function invalidRules(): iterable
    {
        foreach (
            [
            'x', '{"title":"x"}', '[{}]', '[{"ids":[0],"title":"x"}]', '[{"sets":"1","h1":"X"}]',
            '[{"title":"{password}"}]', '[{"body":"{{block}}"}]', '[{"h1":"[[{page}"}]',
            '[{"title":"<img>"}]', '[{"type":"customer","h1":"X"}]', '[{"robots":"index"}]',
            '[{"path":"//bad","title":"x"}]', '[{"path":"/path","canonical":"javascript:alert(1)"}]',
            '[{"canonical":"https://a.com@b.com/path"}]', '[{"canonical":"/%2fexternal"}]',
            '[{"path":"/a/../b","title":"x"}]', '[{"path":"/?id=1","title":"x"}]', '[{"title":null}]',
            '[{"filters":{"value":[]},"h1":"x"}]', '[{"mode":"invalid","h1":"x"}]',
            '[{"type":"category","gallery":"{image.position}"}]',
            '[{"type":"product","title":"{image.role}"}]',
            '[{"type":"product","gallery":"{image.password}"}]',
            '[{"type":"brand","title":"x"}]',
            '[{"type":"brand","path":"/checkout","title":"x"}]',
            '[{"type":"landing","path":"/winter","ids":[1],"title":"x"}]',
            '[{"type":"cms","cms_block":"../invalid"}]',
            '[{"type":"search","cms_block":"support"}]'
            ] as $case
        ) {
            yield [$case];
        }
    }

    #[DataProvider('invalidRules')]
    public function testInvalidInput(string $json): void
    {
        $this->expectException(LocalizedException::class);
        (new Rules(new Text()))->parse($json);
    }

    public function testExactFilterSetAndCategories(): void
    {
        $rules = new Rules(new Text());
        $rule = ['filters' => ['color' => '*', 'size' => 7], 'categories' => [3], 'sets' => [4]];
        $ctx = ['set' => 4, 'categories' => [2,3], 'filters' => ['size' => '7', 'color' => '10,11']];
        self::assertTrue($rules->matches($rule, $ctx));
        $ctx['filters']['price'] = '10-20';
        self::assertFalse($rules->matches($rule, $ctx));
        unset($ctx['filters']['price']);
        $ctx['set'] = 5;
        self::assertFalse($rules->matches($rule, $ctx));
    }

    public function testOrderedRulesAndFillOnlyFallback(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(static fn($path) => match ($path) {
            'kramkit_seo/general/rules' => '[{"type":"product","title":"Common","cron":true},'
                . '{"ids":[7],"priority":10,"title":"Buy {sku}","h1":"{name}"}]',
            'kramkit_seo/product/description' => 'Shop {name}',
            'kramkit_seo/product/keywords' => '{sku}',
            default => ''
        });
        $scope->method('isSetFlag')->willReturn(false);
        $text = new Text();
        $composer = new Composer(new Config($scope), new Rules($text), $text);
        $args = [['type' => 'product', 'id' => 7], ['sku' => '123', 'name' => 'Shoe'], ['description' => 'Manual'], 1];
        self::assertSame(['title' => 'Buy 123', 'h1' => 'Shoe', 'keywords' => '123'], $composer->resolve(...$args));
        self::assertSame(['title' => 'Common'], $composer->resolve(...[...$args, true]));
    }

    public function testLanguageClusterUsesDistinctMembership(): void
    {
        $rules = new Rules(new Text());
        $group = ['en-US' => 'https://example.com/a', 'en-GB' => 'https://example.org/a', 'x-default' => 'https://example.com/a'];
        self::assertSame([$group], $rules->groups(json_encode([$group])));
        $this->expectException(LocalizedException::class);
        $rules->groups(json_encode([$group, $group]));
    }

    public function testGalleryRendersEachImageUsingItsOwnRoleAndOriginalLabel(): void
    {
        $composer = $this->composer([
            4 => [
                ['type' => 'product', 'gallery' => 'Global {name} {image.position}'],
                [
                    'type' => 'product', 'path' => '/boots', 'priority' => 80,
                    'gallery' => '{name} {image.position} {image.role|image.file}[[ ({image.label})]][[ · {image.roles}]]',
                ],
            ],
            8 => [['type' => 'product', 'gallery' => '{image.label}', 'mode' => 'missing']],
        ]);
        $page = ['type' => 'product', 'path' => '/boots'];
        $images = [
            ['file' => '/boot.jpg', 'label' => '<b>Blue</b>', 'position' => 0, 'roles' => ['image', 'small_image']],
            ['file' => '/sole.jpg', 'label' => '', 'position' => 3, 'roles' => []],
        ];
        self::assertSame([
            '/boot.jpg' => 'Boot 0 image (Blue) · image, small_image',
            '/sole.jpg' => 'Boot 3 /sole.jpg',
        ], $composer->galleryLabels($page, ['name' => 'Boot'], $images, 4, 'Fallback'));
        self::assertSame([], $composer->galleryLabels($page, ['name' => 'Boot'], $images, 8, 'Fallback'));
        self::assertSame(['/boot.jpg' => 'Fallback'], $composer->galleryLabels($page, [], $images, 9, 'Fallback'));
        self::assertSame([], $composer->galleryLabels(['type' => 'category'], [], $images, 4, 'Fallback'));
    }

    public function testStoreScopedPathTypesAndCmsBlockResolution(): void
    {
        $composer = $this->composer([
            4 => [
                ['type' => 'landing', 'path' => '/winter', 'title' => 'Winter', 'cms_block' => 'winter-guide'],
                ['type' => 'brand', 'path' => '/brands/acme', 'title' => 'ACME {store}', 'cms_block' => 'acme-story'],
                ['type' => 'cms', 'path' => '/brands/acme', 'title' => 'Generic', 'priority' => -1],
            ],
            8 => [['type' => 'landing', 'path' => '/brands/acme', 'title' => 'Other store']],
        ]);
        self::assertSame('brand', $composer->pathType('/brands/acme', 4));
        self::assertSame('landing', $composer->pathType('/brands/acme', 8));
        self::assertNull($composer->pathType('/brands/acme/', 4));
        self::assertSame(['cms_block' => 'acme-story', 'title' => 'ACME Shop'],
            $composer->resolve(['type' => 'brand', 'path' => '/brands/acme'], ['store' => 'Shop'], [], 4));
        self::assertSame(['cms_block' => 'acme-story', 'title' => 'ACME Shop'],
            $composer->resolve(['type' => 'cms', 'path' => '/brands/acme'], ['store' => 'Shop'], [], 4));
        self::assertSame([], $composer->resolve(['type' => 'product', 'path' => '/brands/acme'], [], [], 4));
    }

    private function composer(array $rules): Composer
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(static fn (string $path, string $scope, int $storeId): string =>
            $path === 'kramkit_seo/general/rules' ? json_encode($rules[$storeId] ?? [], JSON_THROW_ON_ERROR) : '');
        $config->method('isSetFlag')->willReturn(false);
        $text = new Text();
        return new Composer(new Config($config), new Rules($text), $text);
    }
}
