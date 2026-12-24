<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Draft;

use KramKit\SeoSuite\Model\Draft\Client;
use KramKit\SeoSuite\Model\Draft\Prompt;
use Magento\Framework\HTTP\Client\CurlFactory;
use PHPUnit\Framework\TestCase;

final class PromptTest extends TestCase
{
    public function testTwoProviderEnvelopesAndThoughts(): void
    {
        $client = new Client($this->createStub(CurlFactory::class));
        $json = '["Café text"]';
        $first = ['status' => 'completed', 'output' => [
            ['type' => 'reasoning'], ['content' => [['type' => 'output_text', 'text' => $json]]]
        ]];
        $second = ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [
            ['thought' => true, 'text' => 'Private'], ['text' => $json]
        ]]]]];
        self::assertSame($json, $client->extract('openai', $first));
        self::assertSame($json, $client->extract('gemini', $second));
        $this->expectException(\UnexpectedValueException::class);
        $client->extract('openai', ['status' => 'incomplete'] + $first);
    }

    public function testLimitAndUnsafeOutput(): void
    {
        $service = new Prompt();
        $items = ['First', 'First', '<img>', '{{block}}', 'Second'];
        self::assertSame(['First', 'Second'], $service->options(json_encode($items), 'h1', 5));
        self::assertSame(['First'], $service->options(json_encode($items), 'h1', 1));
        $this->expectException(\UnexpectedValueException::class);
        $service->options(json_encode([str_repeat('é', 256), '&lt;script&gt;']), 'meta_title', 2);
    }

    public function testPromptLimitsAndCleansData(): void
    {
        $prompt = (new Prompt())->build(
            ['entity_type' => 'category', 'field' => 'description', 'operation' => 'improve'],
            ['name' => '<b>Trail</b>', 'description' => '{{widget}}'],
            'en_GB',
            'Be concise',
            2
        );
        self::assertStringContainsString('en_GB', $prompt);
        self::assertStringContainsString('Trail', $prompt);
        self::assertStringNotContainsString('<b>', $prompt);
        self::assertStringNotContainsString('widget', $prompt);
    }
}
