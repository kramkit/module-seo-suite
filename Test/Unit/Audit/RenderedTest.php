<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Audit;

use KramKit\SeoSuite\Model\Audit\Rendered;
use KramKit\SeoSuite\Model\Link\StorePath;
use PHPUnit\Framework\TestCase;

final class RenderedTest extends TestCase
{
    public function testPublicOnly(): void
    {
        $checker = new Rendered(new StorePath());
        foreach (['https://other.example/', 'https://example.org/checkout/', 'https://example.org/../admin/'] as $url) {
            self::assertSame(['outside_public_store_paths'], $checker->check('https://example.org/', $url));
        }
    }

    public function testRenderedTags(): void
    {
        $checker = new Rendered(new StorePath());
        $url = 'https://example.org/gb/';
        $head = '<title>Café</title><link rel="canonical" href="' . $url . '">';
        $body = '<h1>Catalog</h1>';
        self::assertSame([], $checker->inspect($url, "<head>$head</head><body>$body</body>"));
        $problems = $checker->inspect($url, '<head>' . $head . $head
            . '<meta name="robots" content="noindex,follow"><script type="application/ld+json">{</script></head>');
        self::assertSame(['check_title', 'check_h1', 'canonical_count_2', 'noindex', 'invalid_json_ld'], $problems);
    }
}
