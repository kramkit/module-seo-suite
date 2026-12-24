<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Faq;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Faq\Management;
use KramKit\SeoSuite\Model\Faq\Translation;
use KramKit\SeoSuite\Model\Faq\TranslationClient;
use KramKit\SeoSuite\Model\Faq\Settings;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\Store;
use PHPUnit\Framework\TestCase;

final class TranslationTest extends TestCase
{
    public function testTranslationReturnsOnlyAReviewableDraft(): void
    {
        $management = $this->createMock(Management::class);
        $management->expects(self::once())->method('find')->with('question', 7)->willReturn([
            'store_id' => 0, 'content' => 'Do you ship?', 'translations' => [3 => 'Previous wording'],
        ]);
        $management->expects(self::never())->method('save');

        $client = $this->createMock(TranslationClient::class);
        $client->expects(self::once())->method('write')->with(
            'openai',
            'fixture-key',
            self::callback(static fn (array $settings): bool =>
                $settings['model'] === 'test-model'
                && str_contains($settings['prompt'], 'en_GB') && str_contains($settings['prompt'], 'Do you ship?'))
        )->willReturn('"Do you deliver?"');

        $lock = $this->createMock(LockManagerInterface::class);
        $lock->expects(self::once())->method('lock')->with('kramkit_faq_translate_question_7_3', 0)->willReturn(true);
        $lock->expects(self::once())->method('unlock')->with('kramkit_faq_translate_question_7_3')->willReturn(true);

        $config = $this->config(true);
        $translation = new Translation($management, $config, $client, new Settings($config), $lock);
        self::assertSame([
            'kind' => 'question', 'id' => 7, 'store_id' => 3, 'source' => 'Do you ship?',
            'current' => 'Previous wording', 'translated' => 'Do you deliver?',
        ], $translation->draft($this->store(), 'question', 7));
    }

    public function testDisabledDraftDoesNotReadOrRequestAnyText(): void
    {
        $management = $this->createMock(Management::class);
        $management->expects(self::never())->method('find');
        $client = $this->createMock(TranslationClient::class);
        $client->expects(self::never())->method('write');
        $config = $this->config(false);
        $translation = new Translation(
            $management,
            $config,
            $client,
            new Settings($config),
            $this->createStub(LockManagerInterface::class)
        );

        $this->expectException(LocalizedException::class);
        $translation->draft($this->store(), 'question', 7);
    }

    private function config(bool $enabled): Config
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn($enabled);
        $scope->method('getValue')->willReturnCallback(static fn (string $path): string => match ($path) {
            'kramkit_seo/draft/provider' => 'openai',
            'kramkit_seo/draft/model' => 'test-model',
            'kramkit_seo/draft/openai_key' => 'fixture-key',
            default => '',
        });
        return new Config($scope);
    }

    private function store(): Store
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(3);
        $store->method('getIsActive')->willReturn(1);
        $store->method('getConfig')->willReturn('en_GB');
        return $store;
    }
}
