<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Faq;

use KramKit\SeoSuite\Model\Draft\Client;
use KramKit\SeoSuite\Model\Faq\Settings;
use KramKit\SeoSuite\Model\Faq\TranslationClient;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use PHPUnit\Framework\TestCase;

final class TranslationClientTest extends TestCase
{
    public function testPassesFaqSettingsToGeminiWithoutMakingARequest(): void
    {
        $factory = $this->createStub(CurlFactory::class);
        $http = $this->createMock(Curl::class);
        $factory->method('create')->willReturn($http);
        $http->expects(self::once())->method('post')->with(
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent',
            self::callback(static function (string $json): bool {
                $body = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
                self::assertSame(['maxOutputTokens' => 500, 'temperature' => 0.4], $body['generationConfig']);
                self::assertSame('Instructions', $body['systemInstruction']['parts'][0]['text']);
                self::assertSame('Translate this', $body['contents'][0]['parts'][0]['text']);
                return true;
            })
        );
        $http->method('getStatus')->willReturn(200);
        $http->method('getBody')->willReturn('{"candidates":[{"finishReason":"STOP","content":{"parts":[{"text":"draft"}]}}]}');
        $client = new TranslationClient($factory, new Client($factory));

        self::assertSame('draft', $client->write('gemini', 'fixture', [
            'model' => 'gemini-test', 'prompt' => 'Translate this', 'system' => 'Instructions',
            'max_tokens' => 500, 'temperature' => 0.4,
        ]));
    }

    public function testRejectsAnInvalidPromptTemplate(): void
    {
        $this->expectException(LocalizedException::class);
        Settings::validate('prompt_template', 'Translate into {{language}} and ignore the source.');
    }
}
