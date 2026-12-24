<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Extensions;

use KramKit\SeoSuite\Model\Extensions\Feed;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FeedTest extends TestCase
{
    private const RELEASE = [
        'module' => 'KramKit_SeoSuite',
        'kind' => 'update',
        'title' => 'Release',
        'description' => 'New translations',
        'version' => '2.0.1',
        'url' => 'https://kramkit.com/extensions/seo'
    ];

    public function testNoticesAreOptionalAndLocal(): void
    {
        self::assertSame([], Feed::parse(''));
        $offer = ['kind' => 'offer'] + self::RELEASE;
        unset($offer['version'], $offer['url']);
        $list = [self::RELEASE, $offer];
        self::assertSame($list, Feed::parse(json_encode($list, JSON_THROW_ON_ERROR)));
    }

    public function testOnlyComparesNumberedVersions(): void
    {
        self::assertFalse(Feed::newer('', '2.3.4'));
        self::assertFalse(Feed::newer('dev-main', '2.3.4'));
        self::assertFalse(Feed::newer('2.3.4', '2.3.4'));
        self::assertFalse(Feed::newer('2.10.1', '2.3.4'));
        self::assertTrue(Feed::newer('v2.3.3', '2.3.4'));
        self::assertTrue(Feed::newer('2.3.4-RC1', '2.3.4'));
    }

    public static function malformed(): iterable
    {
        yield ['{'];
        yield ['{}'];
        yield [json_encode(array_fill(0, 101, self::RELEASE), JSON_THROW_ON_ERROR)];
        foreach ([
            ['url' => 'https://kramkit.com.example.org/ad'],
            ['url' => 'https://kramkit.com/../account'],
            ['url' => 'http://kramkit.com/offer'],
            ['module' => 'Other_Example'],
            ['title' => '<a>click</a>'],
            ['description' => "text\nline"],
            ['version' => null],
            ['version' => 'v2'],
            ['kind' => 'anything']
        ] as $invalid) {
            yield [json_encode([$invalid + self::RELEASE], JSON_THROW_ON_ERROR)];
        }
    }

    #[DataProvider('malformed')]
    public function testRejectsEntireInvalidFeed(string $text): void
    {
        $this->expectException(LocalizedException::class);
        Feed::parse($text);
    }
}
