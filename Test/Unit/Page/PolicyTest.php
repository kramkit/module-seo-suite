<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Page;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Policy;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

final class PolicyTest extends TestCase
{
    public function testEligibilityUsesTargetStoreAndEntityPrecedence(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(static fn($path, $type, $id) => match ($path) {
            'kramkit_seo/general/rules' => $id === 2
                ? '[{"categories":[5],"robots":"NOINDEX,FOLLOW"},{"ids":[4],"canonical":"/main"}]' : '',
            'kramkit_seo/indexing/patterns' => '{"/a/*":"NOINDEX,FOLLOW"}',
            'design/search_engine_robots/default_robots' => 'INDEX,FOLLOW',
            default => ''
        });
        $test = new Policy(new Config($scope), new Rules(new Text()), $scope);
        $ctx = ['type' => 'product', 'id' => 4, 'categories' => [5], 'path' => '/item'];
        $base = 'https://shop.example/en/';
        $url = $base . 'item';
        self::assertTrue($test->eligible($ctx, $url, $base, 1, '', ''));
        self::assertFalse($test->eligible($ctx, $url, $base, 2, '', ''));
        self::assertFalse($test->eligible($ctx, $url, $base, 2, 'INDEX,FOLLOW', ''));
        self::assertTrue($test->eligible($ctx, $url, $base, 2, 'INDEX,FOLLOW', '/item'));
        $ctx['path'] = '/a/item';
        self::assertFalse($test->eligible($ctx, $url, $base, 1, '', ''));
    }

    public function testLandingMustBeAnExplicitPublicPath(): void
    {
        $rules = new Rules(new Text());
        self::assertCount(1, $rules->parse('[{"type":"landing","path":"/blog/post","title":"News"}]'));
        $this->expectException(LocalizedException::class);
        $rules->parse('[{"type":"landing","path":"/customer/account","title":"Private"}]');
    }
}
