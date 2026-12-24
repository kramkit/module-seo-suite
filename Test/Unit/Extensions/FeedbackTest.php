<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Extensions;

use KramKit\SeoSuite\Model\Extensions\Feedback;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FeedbackTest extends TestCase
{
    private const ADDRESS = 'qa@example.org';
    private const MODULES = ['KramKit_SeoSuite' => ['version' => '1.3.5']];
    private const INPUT = [
        'extension' => 'KramKit_SeoSuite',
        'contact' => 'contact@example.org',
        'rating' => '4',
        'feedback' => ' Text ',
        'recipient' => self::ADDRESS,
        'confirm' => '1',
        'version' => 'other',
        'form_key' => 'ignored'
    ];

    public function testTransmitsOnlyReviewedDetailsAndInstalledVersion(): void
    {
        self::assertSame([
            'extension' => 'KramKit_SeoSuite',
            'version' => '1.3.5',
            'rating' => '4',
            'contact' => 'contact@example.org',
            'feedback' => 'Text'
        ], Feedback::validate(self::INPUT, self::MODULES, self::ADDRESS));
    }

    public static function invalid(): iterable
    {
        yield [['recipient' => 'changed@example.org']];
        yield [['recipient' => ''], ''];
        yield [['confirm' => null]];
        yield [['extension' => 'Unknown']];
        yield [['rating' => '0']];
        yield [['rating' => ['5']]];
        yield [['rating' => '6']];
        yield [['contact' => 'not email']];
        yield [['feedback' => '  ']];
        yield [['feedback' => str_repeat('é', 3001)]];
    }

    #[DataProvider('invalid')]
    public function testRequiresCurrentRecipientAndValidFields(array $override, string $recipient = self::ADDRESS): void
    {
        $this->expectException(LocalizedException::class);
        Feedback::validate($override + self::INPUT, self::MODULES, $recipient);
    }
}
