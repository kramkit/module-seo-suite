<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Faq;

use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Faq\Participation;
use KramKit\SeoSuite\Model\Faq\Questions;
use KramKit\SeoSuite\Model\Faq\Storage;
use Magento\Customer\Model\Session;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use PHPUnit\Framework\TestCase;

final class ParticipationTest extends TestCase
{
    public function testVoteIsStoreScopedAndUpdatesTheSameAnonymousVote(): void
    {
        $questions = $this->createStub(Questions::class);
        $questions->method('canVote')->willReturn(true);
        $token = str_repeat('a', 64);
        $session = $this->createStub(Session::class);
        $session->method('getData')->willReturn($token);
        $db = $this->createMock(AdapterInterface::class);
        $db->expects(self::once())->method('insertOnDuplicate')->with(Storage::VOTE, [
            'store_id' => 4, 'answer_id' => 6, 'voter_key' => hash('sha256', $token), 'helpful' => 0,
        ], ['helpful'])->willReturn(1);
        $storage = $this->createStub(Storage::class);
        $storage->method('db')->willReturn($db);
        $storage->method('table')->willReturnArgument(0);

        $service = new Participation(
            $storage,
            $questions,
            $this->createStub(Source::class),
            $this->createStub(LockManagerInterface::class),
            $session
        );
        $service->vote(4, 6, 'no');
    }

    public function testRejectsVoteForUnavailableAnswerBeforeWriting(): void
    {
        $questions = $this->createStub(Questions::class);
        $questions->method('canVote')->willReturn(false);
        $storage = $this->createMock(Storage::class);
        $storage->expects(self::never())->method('db');
        $service = new Participation(
            $storage,
            $questions,
            $this->createStub(Source::class),
            $this->createStub(LockManagerInterface::class),
            $this->createStub(Session::class)
        );

        $this->expectException(LocalizedException::class);
        $service->vote(4, 6, 'yes');
    }
}
