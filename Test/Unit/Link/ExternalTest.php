<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Link;

use KramKit\SeoSuite\Model\Link\External;
use KramKit\SeoSuite\Model\Link\RuleParser;
use KramKit\SeoSuite\Model\Link\StorePath;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

final class ExternalTest extends TestCase
{
    public function testOnlyExplicitExternalTargetsAreAccepted(): void
    {
        $parser = new RuleParser(new StorePath());
        $rule = $parser->parseAdvancedRedirects('/old | external:https://example.org/page | 302 | | | | 1');
        self::assertSame('external:https://example.org/page', $rule[0]['target']);
        $allowed = static fn($url) => External::allowed($url, 'Example.org, shop.test', 'https://shop.test/');
        self::assertTrue($allowed('https://example.org/page?key=1#faq'));
        foreach (['https://sub.example.org/', 'http://example.org', 'https://example.org:8443/',
            'https://shop.test/', 'https://user@example.org/', 'https://example.org/%0a', '//example.org/'] as $url) {
            self::assertFalse($allowed($url));
        }
        $this->expectException(LocalizedException::class);
        $parser->parseAdvancedRedirects('external:https://example.org | /local | 301 | | | | 1');
    }
}
