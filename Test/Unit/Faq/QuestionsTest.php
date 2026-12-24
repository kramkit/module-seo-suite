<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Faq;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Faq\Questions;
use KramKit\SeoSuite\Model\Faq\Settings;
use KramKit\SeoSuite\Model\Faq\Storage;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

final class QuestionsTest extends TestCase
{
    public function testSchemaUsesOnlyDeduplicatedVisibleQuestionsAndAnswers(): void
    {
        $rows = [
            $this->row(3, 11, 'Café payment?', 'Card.', 'Payments'),
            $this->row(10, 12, 'Delivery?', 'By post.', 'Delivery'),
            $this->row(3, 11, 'Café payment?', 'Card.', 'Another group'),
            $this->row(7, 13, ' CAFÉ PAYMENT? ', ' card. ', 'Another group'),
            $this->row(7, 14, 'CAFÉ PAYMENT?', 'Cash.', 'Another group'),
        ];
        $visible = Questions::aggregate($rows, [3, 7, 10]);

        self::assertSame([3, 10], array_column($visible, 'question_id'));
        self::assertSame([11, 14], array_column($visible[0]['answers'], 'id'));
        self::assertSame('Payments', $visible[0]['group_title']);
        self::assertSame([
            '@type' => 'FAQPage',
            'mainEntity' => [
                [
                    '@type' => 'Question', 'name' => 'Café payment?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => "Card.\n\nCash."],
                ],
                [
                    '@type' => 'Question', 'name' => 'Delivery?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'By post.'],
                ],
            ],
        ], Questions::schema($visible));
        self::assertSame([], Questions::schema([]));
    }

    public function testDisabledStoreDoesNotQueryPublicFaqRows(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(false);
        $storage = $this->createMock(Storage::class);
        $storage->expects(self::never())->method('db');
        $config = new Config($scope);
        $questions = new Questions($storage, $config, new Settings($config), $this->createStub(CacheInterface::class));

        self::assertSame([], $questions->forPage(1, 'product', 1, '/product.html'));
        self::assertSame([], $questions->landing(1, 'term', 0, 1)['questions']);
        self::assertFalse($questions->canVote(1, 14));
    }

    private function row(int $question, int $answer, string $text, string $response, string $title): array
    {
        return [
            'question_id' => $question, 'answer_id' => $answer,
            'question' => $text, 'answer' => $response, 'group_title' => $title,
        ];
    }
}
