<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use KramKit\SeoSuite\Model\Audit\Source;
use Magento\Customer\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Api\Data\StoreInterface;

class Participation
{
    private const SESSION_VOTER = 'kramkit_faq_voter';
    private const SESSION_SUBMISSION = 'kramkit_faq_last_submission';

    public function __construct(
        private readonly Storage $storage,
        private readonly Questions $questions,
        private readonly Source $catalog,
        private readonly LockManagerInterface $lock,
        private readonly Session $session
    ) {
    }

    public function submit(StoreInterface $store, mixed $question, mixed $type, mixed $target): void
    {
        $storeId = (int) $store->getId();
        if (!$this->questions->feature('submissions', $storeId)) {
            throw new LocalizedException(__('FAQ question submission is unavailable.'));
        }
        $question = Fields::plain($question, 255);
        if (!is_string($type) || !in_array($type, [...Fields::TYPES, 'path', 'landing'], true)) {
            throw new LocalizedException(__('Invalid FAQ question context.'));
        }
        $reference = $type === 'landing' ? '' : $this->reference($store, $type, $target);
        $last = (int) $this->session->getData(self::SESSION_SUBMISSION);
        if ($last > time() - 30) {
            throw new LocalizedException(__('Wait before submitting another FAQ question.'));
        }
        $mutex = 'kramkit_faq_submission_' . $storeId;
        if (!$this->lock->lock($mutex, 2)) {
            throw new LocalizedException(__('Please try submitting the FAQ question again.'));
        }

        try {
            $db = $this->storage->db();
            $table = $this->storage->table(Storage::ENTRY);
            $recent = $db->select()->from($table, [new \Zend_Db_Expr('COUNT(*)')])
                ->where('store_id = ?', $storeId)
                ->where('submitted = ?', 1)
                ->where('created_at >= ?', gmdate('Y-m-d H:i:s', time() - 60));
            if ((int) $db->fetchOne($recent) >= 25) {
                throw new LocalizedException(__('FAQ question submission is busy. Please try again shortly.'));
            }

            $db->insert($table, [
                'kind' => 'question', 'content' => $question, 'status' => 'pending', 'store_id' => $storeId,
                'submitted' => 1, 'target_type' => $type, 'target_value' => $reference,
            ]);
            $this->session->setData(self::SESSION_SUBMISSION, time());
        } finally {
            $this->lock->unlock($mutex);
        }
    }

    /** @return array{up:int, total:int} */
    public function counts(int $storeId, int $answerId): array
    {
        $db = $this->storage->db();
        $row = $db->fetchRow($db->select()->from($this->storage->table(Storage::VOTE), [
            'up' => new \Zend_Db_Expr('SUM(helpful)'), 'total' => new \Zend_Db_Expr('COUNT(*)'),
        ])->where('store_id = ?', $storeId)->where('answer_id = ?', $answerId));
        return ['up' => (int) ($row['up'] ?? 0), 'total' => (int) ($row['total'] ?? 0)];
    }

    public function vote(int $storeId, int $answerId, string $choice): void
    {
        if (!in_array($choice, ['yes', 'no'], true) || !$this->questions->canVote($storeId, $answerId)) {
            throw new LocalizedException(__('FAQ voting is unavailable for this answer.'));
        }

        $voter = $this->session->getData(self::SESSION_VOTER);
        if (!is_string($voter) || !preg_match('/^[a-f0-9]{64}$/D', $voter)) {
            $voter = bin2hex(random_bytes(32));
            $this->session->setData(self::SESSION_VOTER, $voter);
        }

        $this->storage->db()->insertOnDuplicate($this->storage->table(Storage::VOTE), [
            'store_id' => $storeId, 'answer_id' => $answerId,
            'voter_key' => hash('sha256', $voter), 'helpful' => (int) ($choice === 'yes'),
        ], ['helpful']);
    }

    private function reference(StoreInterface $store, string $type, mixed $target): string
    {
        if ($type === 'path' && is_string($target)) {
            return Fields::path($target);
        }
        $id = Fields::id($target);
        if (!$this->catalog->read($store, $type, [$id])->valid()) {
            throw new LocalizedException(__('The FAQ question page is unavailable for this store view.'));
        }
        return (string) $id;
    }
}
