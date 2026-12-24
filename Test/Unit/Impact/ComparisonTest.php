<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Impact;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Impact\Comparison;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

final class ComparisonTest extends TestCase
{
    public function testTheDraftUsesThePublishedResolverWithoutChangingItsCachedRules(): void
    {
        $raw = '[{"type":"product","title":"Saved {sku}"}]';
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(false);
        $scope->method('getValue')->willReturnCallback(
            static fn ($path) => $path === 'kramkit_seo/general/rules' ? $raw : ''
        );
        $text = new Text();
        $rules = new Rules($text);
        $composer = new Composer(new Config($scope), $rules, $text);
        $draft = $rules->parse(<<<'JSON'
        [
            {"type":"product","title":"Default","robots":"INDEX,FOLLOW","h1":"Default heading"},
            {"type":"product","priority":8,"title":"New {sku}","h1":"{attr.unavailable}",
             "conditions":{"match":"all","terms":[{"field":"price","op":"gte","value":"20"}]}},
            {"type":"product","priority":8,"title":"Tie","mode":"missing","description":"Draft description"},
            {"type":"product","priority":99,"ids":[5],"robots":"NOINDEX,FOLLOW"}
        ]
        JSON, true);
        $ctx = ['type' => 'product', 'path' => '/test', 'price' => '20.00', 'id' => 7];
        $data = ['sku' => 'AB-04'];
        $original = ['description' => 'Keep this'];
        $before = $composer->resolve($ctx, $data, $original, 1);
        $preview = $composer->explain($ctx, $data, $original, 1, $draft);
        self::assertSame('Saved AB-04', $before['title']);
        self::assertSame('New AB-04', $preview['output']['title']);
        self::assertSame([2, 3, 1], $preview['claims']['title']);
        self::assertSame([1], $preview['claims']['robots']);
        self::assertSame('empty', $preview['blocked']['h1']);
        self::assertSame('filled', $preview['blocked']['description']);
        self::assertArrayNotHasKey('description', $preview['output']);
        self::assertSame($before, $composer->resolve($ctx, $data, $original, 1));
        self::assertArrayNotHasKey('_position', $rules->parse($raw)[0]);
    }

    public function testWarningsIncludeCatalogPeersOutsideTheSelectedType(): void
    {
        $before = ['title' => 'Blue', 'robots' => 'INDEX,FOLLOW', 'canonical' => '/blue'];
        $after = ['title' => 'Café Store', 'robots' => 'NOINDEX,FOLLOW', 'canonical' => ''];
        $trace = ['claims' => ['title' => [2, 1], 'robots' => [1]], 'blocked' => ['title' => 'override']];
        $empty = ['claims' => [], 'blocked' => []];
        $second = ['title' => "  CAFÉ \nStore  "] + $after;
        $matches = [
            'title' => ['count' => 3, 'peers' => [['type' => 'product', 'id' => 8], ['type' => 'cms', 'id' => 5]]],
        ];
        $other = ['title' => ['count' => 3, 'peers' => [['type' => 'product', 'id' => 5]]]];
        $rows = [
            Comparison::annotate(Comparison::row(5, '/blue', $before, $after, $trace), $matches, 'product'),
            Comparison::annotate(Comparison::row(8, '/green', $second, $second, $empty), $other, 'product'),
            Comparison::annotate(Comparison::row(9, '/orange', $before, $before, $empty), [], 'product'),
        ];
        self::assertSame(Comparison::digest(1, 'title', $after['title']), Comparison::digest(1, 'title', $second['title']));
        self::assertSame($matches, $rows[0]['matches']);
        self::assertSame(['title', 'robots', 'canonical'], $rows[0]['changes']);
        self::assertSame(['overlap', 'blocked', 'noindex', 'canonical', 'duplicate'], $rows[0]['warnings']);
        self::assertSame([8], $rows[0]['duplicates']);
        self::assertSame([5], $rows[1]['duplicates']);
        self::assertSame(['duplicate'], $rows[1]['warnings']);
        self::assertSame([], $rows[2]['warnings']);
        self::assertSame([], $rows[2]['changes']);
    }

    public function testLongTitlesAreComparedBeforeTheDisplayLimitIsApplied(): void
    {
        $shared = str_repeat('Ä', 2200);
        $a = ['title' => $shared . 'A', 'robots' => 'INDEX,FOLLOW', 'canonical' => ''];
        $b = ['title' => $shared . 'B'] + $a;
        $trace = ['claims' => [], 'blocked' => []];
        self::assertNotSame(Comparison::digest(1, 'title', $a['title']), Comparison::digest(1, 'title', $b['title']));
        $rows = [
            Comparison::annotate(Comparison::row(1, '/a', $a, $a, $trace), [], 'cms'),
            Comparison::annotate(Comparison::row(2, '/b', $a, $b, $trace), [], 'cms'),
        ];
        self::assertSame([], $rows[0]['warnings']);
        self::assertSame(2048, mb_strlen($rows[1]['after']['title']));
        self::assertSame(['title'], $rows[1]['changes']);
    }

    public function testBlanksAreIgnoredAndUnicodeGroupsAreScopedToOneFieldAndScan(): void
    {
        self::assertNull(Comparison::digest(1, 'title', " \n\u{00a0}\t"));
        $key = Comparison::digest(1, 'title', 'Café Straße');
        self::assertSame($key, Comparison::digest(1, 'title', "Cafe\u{0301}\u{2002}STRASSE"));
        self::assertNotSame($key, Comparison::digest(2, 'title', 'Café Straße'));
        self::assertNotSame($key, Comparison::digest(1, 'description', 'Café Straße'));
        $row = Comparison::annotate(
            ['before' => [], 'after' => [], 'warnings' => []],
            ['description' => ['count' => 4], 'h1' => ['count' => 2]],
            'category'
        );
        self::assertSame(['duplicate_description', 'duplicate_h1'], $row['warnings']);
    }
}
