<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Page;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\ProductConditions;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Catalog\Helper\Data as CatalogConfig;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\Collection;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as Attributes;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as Products;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

final class ProductConditionsTest extends TestCase
{
    public function testDraftUsesRawOptionsAndDecimalsAndTreatsUnavailableValuesAsMissing(): void
    {
        $conditions = $this->conditions();
        $raw = $this->rule([
            ['field' => 'attribute', 'code' => 'color', 'op' => 'eq', 'value' => '14'],
            ['field' => 'attribute', 'code' => 'activity', 'op' => 'eq', 'value' => '17'],
            ['field' => 'attribute', 'code' => 'activity', 'op' => 'neq', 'value' => '7'],
            ['field' => 'attribute', 'code' => 'length', 'op' => 'gt', 'value' => '10.499999'],
            ['field' => 'attribute', 'code' => 'waterproof', 'op' => 'eq', 'value' => '0'],
            ['field' => 'price', 'op' => 'lte', 'value' => '49.95'],
        ]);
        $rules = new Rules(new Text());
        $parsed = $rules->parse($raw, true);
        $conditions->validate($parsed);
        self::assertSame(1, $parsed[0]['_position']);
        self::assertSame(['attributes' => [], 'price' => false], $conditions->fields(2));
        $fields = $conditions->fields(2, $raw);
        $product = new DataObject([
            'id' => 33, 'color' => 14, 'activity' => '16,17', 'length' => '10.500000',
            'waterproof' => false, 'price' => '49.9500', 'special_price' => '20.00',
        ]);
        $base = ['type' => 'product'];
        self::assertTrue($rules->matches($parsed[0], $base + $conditions->context($product, $fields), 2));
        $scoped = $conditions->context($product, $fields, [33 => '55.00']);
        self::assertFalse($rules->matches($parsed[0], $base + $scoped, 2));
        self::assertFalse($rules->matches($parsed[0], $base + $conditions->context($product, $fields, []), 2));
        $product->setData('color', 'Blue');
        self::assertFalse($rules->matches($parsed[0], $base + $conditions->context($product, $fields), 2));

        $negative = $this->rule([['field' => 'attribute', 'code' => 'activity', 'op' => 'neq', 'value' => '7']]);
        $product->setData('activity', '');
        self::assertFalse($rules->matches(
            $rules->parse($negative)[0],
            $base + $conditions->context($product, $conditions->fields(2, $negative)),
            2
        ));
    }

    public function testOptionsAndValidationShareThePublicCatalogAllowlist(): void
    {
        $conditions = $this->conditions();
        self::assertSame(['activity', 'color', 'length', 'waterproof'], array_column($conditions->options(), 'code'));
        $raw = $this->rule([['field' => 'attribute', 'code' => 'private_note', 'op' => 'neq', 'value' => 'Test']]);
        $this->expectException(LocalizedException::class);
        (new Rules(new Text()))->parse($raw);
    }

    public function testRemovedAttributeIsUnavailableAtRuntimeAndRejectedByInteractiveValidation(): void
    {
        $conditions = $this->conditions();
        $raw = $this->rule([['field' => 'attribute', 'code' => 'finish', 'op' => 'neq', 'value' => 'Matte']]);
        $rules = new Rules(new Text());
        $parsed = $rules->parse($raw);
        $ctx = $conditions->context(new DataObject(['finish' => 'Gloss']), $conditions->fields(1, $raw));
        self::assertFalse($rules->matches($parsed[0], ['type' => 'product'] + $ctx, 1));
        $this->expectException(LocalizedException::class);
        $conditions->validate($parsed);
    }

    private function conditions(): ProductConditions
    {
        $definitions = [
            ['attribute_code' => 'color', 'frontend_input' => 'select'],
            ['attribute_code' => 'activity', 'frontend_input' => 'multiselect', 'is_filterable' => 1],
            [
                'attribute_code' => 'length', 'frontend_input' => 'text',
                'backend_type' => 'decimal', 'is_visible_on_front' => 1,
            ],
            ['attribute_code' => 'waterproof', 'frontend_input' => 'boolean', 'used_in_product_listing' => 1],
            ['attribute_code' => 'private_note', 'frontend_input' => 'text', 'is_visible_on_front' => 1],
            ['attribute_code' => 'finish', 'frontend_input' => 'text'],
            ['attribute_code' => 'manual', 'frontend_input' => 'file', 'is_visible_on_front' => 1],
        ];
        $collection = $this->createStub(Collection::class);
        $collection->method('getItems')->willReturn(array_map(
            static fn (array $definition): Attribute => (new \ReflectionClass(Attribute::class))
                ->newInstanceWithoutConstructor()->setData($definition + ['is_user_defined' => 1]),
            $definitions
        ));
        $attributes = $this->createStub(Attributes::class);
        $attributes->method('create')->willReturn($collection);
        return new ProductConditions(
            new Config($this->createStub(ScopeConfigInterface::class)),
            $attributes,
            $this->createStub(Products::class),
            $this->createStub(CatalogConfig::class)
        );
    }

    private function rule(array $terms): string
    {
        return json_encode([[
            'type' => 'product', 'title' => 'Trail gear',
            'conditions' => ['match' => 'all', 'terms' => $terms],
        ]], JSON_THROW_ON_ERROR);
    }
}
