<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Faq;

use KramKit\SeoSuite\Block\Faq\QuestionDraft;
use Magento\Customer\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

final class QuestionDraftTest extends TestCase
{
    public function testInvalidTargetsNeverBecomeGeneralQuestions(): void
    {
        self::assertSame([], QuestionDraft::context('landing', ''));
        self::assertSame(['type' => 'path', 'target' => '/help'], QuestionDraft::context('path', '/help/'));
        $this->expectException(LocalizedException::class);
        QuestionDraft::context('product', '0');
    }

    public function testOnlyTheOriginalStoreAndPageCanConsumeTheDraft(): void
    {
        $session = new class extends Session {
            public function __construct()
            {
                $this->storage = new \Magento\Framework\Session\Storage();
            }
        };
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(2, 1, 2, 2);
        $manager = $this->createStub(StoreManagerInterface::class);
        $manager->method('getStore')->willReturn($store);
        $draft = new QuestionDraft($session, $manager);

        $draft->keep(QuestionDraft::context('category', '9'), 'How wide?');
        self::assertSame('', $draft->read('category', '9'));
        self::assertSame('', $draft->read('product', '9'));
        self::assertSame('How wide?', $draft->read('category', '9'));
        self::assertSame('', $draft->read('category', '9'));
        $draft->keep([], str_repeat('a', 256));
        self::assertSame('', $draft->read('landing', ''));
    }
}
