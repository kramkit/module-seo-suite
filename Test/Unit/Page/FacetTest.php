<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Page;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

final class FacetTest extends TestCase
{
    public function testExactAndPartialMatchingHaveSeparatePrecedence(): void
    {
        $rules = [
            ['filters' => ['a' => '*'], 'title' => 'any'],
            ['filters' => ['a' => 4], 'title' => 'option'],
            ['filters' => ['b' => '*'], 'title' => 'second'],
            ['filters' => ['a' => 4, 'b' => 5], 'title' => 'exact']
        ];
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(false);
        $scope->method('getValue')->willReturnCallback(static fn($path, $scope, $id) => match ($path) {
            'kramkit_seo/general/rules' => json_encode($rules),
            'kramkit_seo/indexing/filter_match' => [1 => 'first', 2 => 'last'][$id] ?? 'exact',
            default => ''
        });
        $composer = new Composer(new Config($scope), new Rules(new Text()), new Text());
        $title = static fn($store, $filters) => $composer->resolve(
            ['type' => 'filtered', 'filters' => $filters], [], [], $store
        )['title'] ?? null;
        self::assertSame('option', $title(1, ['a' => 4]));
        self::assertSame('option', $title(1, ['a' => 4, 'b' => 8]));
        self::assertSame('second', $title(2, ['a' => 4, 'b' => 8]));
        self::assertSame('exact', $title(2, ['b' => 5, 'a' => 4]));
        self::assertNull($title(3, ['a' => 4, 'b' => 8]));
    }
}
