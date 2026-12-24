<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Draft;

use KramKit\SeoSuite\Model\Draft\Options;
use PHPUnit\Framework\TestCase;

final class OptionsTest extends TestCase
{
    public function testSettings(): void
    {
        foreach (['*/5 * * * *', '10 2 * * *', '0,30 9-15/2 12 1,2 0-6'] as $value) {
            self::assertTrue(Options::valid('cron_schedule', $value));
        }
        foreach (['', '* * *', '60 * * * *', '*/0 * * * *', '* 9-4 * * *', '0 0 1 0 0'] as $value) {
            self::assertFalse(Options::valid('cron_schedule', $value));
        }
        self::assertTrue(Options::valid('temperature', ''));
        self::assertTrue(Options::valid('temperature', '0.25'));
        self::assertFalse(Options::valid('temperature', '2.3'));
        self::assertFalse(Options::valid('attempts', '0'));
        self::assertFalse(Options::valid('quota_hours', '169'));
    }
}
