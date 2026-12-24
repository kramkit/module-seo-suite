<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Markup;

use KramKit\SeoSuite\Model\Page\Markup\Options;
use KramKit\SeoSuite\Model\Page\Markup\StructuredRules;
use PHPUnit\Framework\TestCase;

final class StructuredRulesTest extends TestCase
{
    public function testScopedRulesUseLiteralValuesAndKeepGraphReferences(): void
    {
        $rules = Options::parse('structured_rules', <<<'JSON'
        {
            "guide":{"types":["cms"],"paths":["/guides/*"],"node":{"@type":"Article","headline":"{{title}}",
                "author":{"@type":"Organization","name":"{{store}}"}},"speakable":["h1",".intro"]},
            "page":{"types":["cms"],"paths":["/guides/bike"],
                "node":{"@type":"WebPage","name":"Details"},"replace":true},
            "missing":{"types":["cms"],"node":{"@type":"ImageObject","url":"{{image}}"}},
            "absent":{"types":["cms"],"node":{"@type":"Product","name":"Unknown"},"replace":true}
        }
        JSON);
        $url = 'https://example.org/guides/bike';
        $values = ['url' => $url, 'title' => 'A "{{store}}" <test>', 'store' => 'Trail'];
        $original = [['@type' => 'WebPage', '@id' => $url . '#webpage', 'description' => 'Old']];
        $graph = StructuredRules::apply($original, $rules, 'cms', '/guides/bike', $values);
        self::assertCount(2, $graph);
        self::assertArrayNotHasKey('description', $graph[0]);
        self::assertSame($url . '#webpage', $graph[0]['@id']);
        self::assertSame('Details', $graph[0]['name']);
        self::assertSame(['h1', '.intro'], $graph[0]['speakable']['cssSelector']);
        self::assertSame($values['title'], $graph[1]['headline']);
        self::assertSame('Trail', $graph[1]['author']['name']);
        self::assertSame($url . '#custom-guide', $graph[1]['@id']);
        self::assertSame($original, StructuredRules::apply($original, $rules, 'cms', '/other', $values));
        self::assertSame($original, StructuredRules::apply($original, $rules, 'product', '/guides/bike', $values));
    }

    public function testStandaloneReadAloudRulesShareAWebpage(): void
    {
        $rules = Options::parse('structured_rules', '{"a":{"types":["product"],"speakable":["h1"]},'
            . '"b":{"types":["product"],"speakable":["h1","#about .summary"]}}');
        $graph = StructuredRules::apply([], $rules, 'product', '/a', ['url' => 'https://example.org/a']);
        self::assertCount(1, $graph);
        self::assertSame('WebPage', $graph[0]['@type']);
        self::assertSame(['h1', '#about .summary'], $graph[0]['speakable']['cssSelector']);
    }

    public function testInvalidRulesFailBeforePublication(): void
    {
        foreach (
            [
            '"paths":["//host/*"],"speakable":["h1"]', '"paths":["/*/bad"],"speakable":["h1"]',
            '"speakable":["[onload]"]', '"speakable":["h1"],"replace":true', '"node":null',
            '"node":{"@type":"Article","name":"{{private}}"}', '"node":{"@type":"FAQPage","name":"A"}',
            '"node":{"@type":"Product","@id":"custom"}', '"node":{"@type":"Article","author":{"@context":"x"}}',
            '"node":{"@type":"Article","name":"<script>"}', '"node":{"@type":"Article","url":"javascript:test"}',
            ] as $invalid
        ) {
            try {
                Options::parse('structured_rules', '{"test":{"types":["cms"],' . $invalid . '}}');
                self::fail($invalid);
            } catch (\InvalidArgumentException $expected) {
                self::assertNotEmpty($expected->getMessage());
            }
        }
    }
}
