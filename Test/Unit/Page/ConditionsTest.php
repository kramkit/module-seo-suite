<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Page;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\Policy;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConditionsTest extends TestCase
{
    public function testAnyConditionCombinesWithLegacySelectors(): void
    {
        $rules = new Rules(new Text());
        $rule = $rules->parse('[{"type":"product","sets":[4],"title":"Hiking boots","conditions":{"match":"any",'
            . '"terms":[{"field":"sku","op":"starts","value":"BT-"},{"field":"category","op":"eq","value":12}]}}]')[0];
        $context = ['type' => 'product', 'sku' => 'BT-23', 'set' => 4, 'categories' => [9]];

        self::assertTrue($rules->matches($rule, $context));
        self::assertTrue($rules->matches($rule, ['sku' => 'TS-23', 'categories' => [12]] + $context));
        self::assertFalse($rules->matches($rule, ['sku' => 'TS-23'] + $context));
        self::assertFalse($rules->matches($rule, ['set' => 3] + $context));
        self::assertFalse($rules->matches($rule, ['type' => 'category'] + $context));
    }

    public function testAllConditionsDriveMetadataAndEligibilityInTheSameStore(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(false);
        $scope->method('getValue')->willReturnCallback(static fn(string $name): string => match ($name) {
            'kramkit_seo/general/rules' => '[{"type":"product","title":"Outlet {sku}","canonical":"/outlet",'
                . '"robots":"NOINDEX,FOLLOW","cron":true,"conditions":{"match":"all","terms":['
                . '{"field":"sku","op":"contains","value":"-SALE-"},{"field":"store","op":"eq","value":2}]}}]',
            'design/search_engine_robots/default_robots' => 'INDEX,FOLLOW',
            default => '',
        });
        $text = new Text();
        $rules = new Rules($text);
        $config = new Config($scope);
        $composer = new Composer($config, $rules, $text);
        $policy = new Policy($config, $rules, $scope);
        $ctx = ['type' => 'product', 'id' => 23, 'sku' => 'BT-SALE-23', 'path' => '/boots'];
        $base = 'https://store.example/';
        $url = $base . 'boots';

        self::assertSame(
            ['robots' => 'NOINDEX,FOLLOW', 'canonical' => '/outlet', 'title' => 'Outlet BT-SALE-23'],
            $composer->resolve($ctx, ['sku' => $ctx['sku']], [], 2)
        );
        self::assertSame('Outlet BT-SALE-23', $composer->resolve($ctx, ['sku' => $ctx['sku']], [], 2, true)['title']);
        self::assertSame([], $composer->resolve($ctx, ['sku' => $ctx['sku']], [], 1));
        self::assertFalse($policy->eligible($ctx, $url, $base, 2, '', ''));
        self::assertTrue($policy->eligible($ctx, $url, $base, 1, '', ''));
        self::assertTrue($policy->eligible(['sku' => 'BT-23'] + $ctx, $url, $base, 2, '', ''));
    }

    public function testMissingValuesCannotSatisfyNegativeComparisons(): void
    {
        $rules = new Rules(new Text());
        $rule = $rules->parse('[{"title":"Selected","conditions":{"match":"all","terms":['
            . '{"field":"sku","op":"neq","value":"ABC"},{"field":"category","op":"neq","value":9}]}}]')[0];

        self::assertFalse($rules->matches($rule, ['type' => 'product', 'categories' => []]));
        self::assertFalse($rules->matches($rule, ['type' => 'product', 'sku' => 'XYZ']));
        self::assertFalse($rules->matches($rule, ['type' => 'cms', 'sku' => 'XYZ', 'categories' => []]));
        self::assertTrue($rules->matches($rule, ['type' => 'product', 'sku' => 'XYZ', 'categories' => []]));
    }

    public function testLandingRouteConditionIsEvaluatedDuringClassification(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(false);
        $scope->method('getValue')->willReturn('[{"type":"landing","path":"/summer","title":"Summer",'
            . '"conditions":{"match":"all","terms":[{"field":"store","op":"eq","value":2}]}}]');
        $text = new Text();
        $composer = new Composer(new Config($scope), new Rules($text), $text);

        self::assertSame('landing', $composer->pathType('/summer', 2));
        self::assertNull($composer->pathType('/summer', 1));
    }

    public static function invalidRules(): iterable
    {
        $cases = [
            'empty group' => ['product', ['match' => 'all', 'terms' => []]],
            'unknown mode' => ['product', ['match' => 'none', 'terms' => [['field' => 'sku', 'op' => 'eq', 'value' => 'A']]]],
            'missing entity ID' => ['product', ['match' => 'all', 'terms' => [['field' => 'id', 'op' => 'eq', 'value' => 0]]]],
            'invalid category operator' => ['product', ['match' => 'all',
                'terms' => [['field' => 'category', 'op' => 'contains', 'value' => 12]]]],
            'private path syntax' => ['product', ['match' => 'all',
                'terms' => [['field' => 'path', 'op' => 'eq', 'value' => '//external.example']]]],
            'campaign cannot match SKU' => ['landing', ['match' => 'all',
                'terms' => [['field' => 'sku', 'op' => 'eq', 'value' => 'A']]]],
            'category cannot match SKU' => ['category', ['match' => 'all',
                'terms' => [['field' => 'sku', 'op' => 'eq', 'value' => 'A']]]],
            'price needs product type' => ['', ['match' => 'all',
                'terms' => [['field' => 'price', 'op' => 'eq', 'value' => '49']]]],
            'unsupported price operator' => ['product', ['match' => 'all',
                'terms' => [['field' => 'price', 'op' => 'contains', 'value' => '49']]]],
            'scientific notation price' => ['product', ['match' => 'all',
                'terms' => [['field' => 'price', 'op' => 'eq', 'value' => '5e2']]]],
            'numeric JSON price' => ['product', ['match' => 'all',
                'terms' => [['field' => 'price', 'op' => 'eq', 'value' => 49]]]],
            'price cannot have a code' => ['product', ['match' => 'all',
                'terms' => [['field' => 'price', 'code' => 'color', 'op' => 'eq', 'value' => '49']]]],
            'attribute needs a code' => ['product', ['match' => 'all',
                'terms' => [['field' => 'attribute', 'op' => 'eq', 'value' => '14']]]],
            'unsafe attribute' => ['product', ['match' => 'all',
                'terms' => [['field' => 'attribute', 'code' => 'supplier_cost', 'op' => 'lt', 'value' => '49']]]],
            'category cannot match attribute' => ['category', ['match' => 'all',
                'terms' => [['field' => 'attribute', 'code' => 'color', 'op' => 'eq', 'value' => '14']]]],
            'long group' => ['product', ['match' => 'all', 'terms' => array_fill(0, 25,
                ['field' => 'sku', 'op' => 'eq', 'value' => 'A'])]],
        ];
        foreach ($cases as $label => [$type, $conditions]) {
            yield $label => [json_encode([
                ['type' => $type, 'path' => '/summer', 'title' => 'Summer', 'conditions' => $conditions],
            ], JSON_THROW_ON_ERROR)];
        }
    }

    #[DataProvider('invalidRules')]
    public function testRejectsInvalidConditionGroups(string $json): void
    {
        $this->expectException(LocalizedException::class);
        (new Rules(new Text()))->parse($json);
    }
}
