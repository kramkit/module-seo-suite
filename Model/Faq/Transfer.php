<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use Generator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Throwable;

class Transfer
{
    private const COLUMNS = ['block_name', 'question', 'answer', 'sort_order', 'encoding'];
    private const MAX_BYTES = 25 * 1024 * 1024;
    private const MAX_ROWS = 10000;

    public function __construct(
        private readonly Storage $storage,
        private readonly Management $management,
        private readonly LockManagerInterface $lock
    ) {
    }

    /** @return list<array{block_name:string,question:string,answer:string,sort_order:int}> */
    public function read(string $path): array
    {
        if (!is_file($path) || filesize($path) > self::MAX_BYTES) {
            throw new LocalizedException(__('Choose a readable FAQ CSV file of up to 25 MiB.'));
        }
        $file = @fopen($path, 'rb');
        if ($file === false) {
            throw new LocalizedException(__('Could not open the FAQ CSV file.'));
        }

        try {
            $header = fgetcsv($file, 0, ',', '"', '');
            if ($header === false) {
                throw new LocalizedException(__('The FAQ CSV file is empty.'));
            }
            if (isset($header[0])) {
                $header[0] = preg_replace('/^\xef\xbb\xbf/', '', (string) $header[0]);
            }
            if (array_diff(['block_name', 'question', 'answer'], $header)
                || array_diff($header, self::COLUMNS) || count(array_unique($header)) !== count($header)
            ) {
                throw new LocalizedException(__('FAQ CSV requires block_name, question and answer columns.'));
            }

            $records = [];
            $number = 1;
            while (($line = fgetcsv($file, 0, ',', '"', '')) !== false) {
                ++$number;
                if ($line === [null]) {
                    continue;
                }
                if (count($records) >= self::MAX_ROWS || count($line) !== count($header)) {
                    throw new LocalizedException(__('Invalid FAQ CSV line %1 or the row limit was exceeded.', $number));
                }
                try {
                    $records[] = $this->record(array_combine($header, $line));
                } catch (LocalizedException $error) {
                    throw new LocalizedException(__('FAQ CSV line %1: %2', $number, $error->getMessage()), $error);
                }
            }

            return $records;
        } finally {
            fclose($file);
        }
    }

    public function apply(int $storeId, array $records): array
    {
        if ($records === []) {
            return ['blocks' => 0, 'entries' => 0, 'pairs' => 0];
        }
        $mutex = 'kramkit_seo_faq_csv';
        if (!$this->lock->lock($mutex, 0)) {
            throw new LocalizedException(__('Another FAQ CSV import is already running.'));
        }

        $counts = ['blocks' => 0, 'entries' => 0, 'pairs' => 0];
        $db = $this->storage->db();
        try {
            $db->beginTransaction();
            try {
                foreach ($records as $record) {
                    $group = $this->group($storeId, $record['block_name'], $counts);
                    $question = $this->entry($storeId, 'question', $record['question'], $counts);
                    $answer = $this->entry($storeId, 'answer', $record['answer'], $counts);
                    $this->pair($group, $question, $answer, $record['sort_order'], $counts);
                }
                $db->commit();
            } catch (Throwable $error) {
                $db->rollBack();
                throw $error;
            }
        } finally {
            $this->lock->unlock($mutex);
        }

        if (array_sum($counts) > 0) {
            $this->management->invalidate();
        }
        return $counts;
    }

    /** @return Generator<string> */
    public function export(int $storeId): Generator
    {
        $db = $this->storage->db();
        $select = $db->select()->from(['g' => $this->storage->table(Storage::GROUP)], [
            'block_name' => new \Zend_Db_Expr('COALESCE(gv.title, g.title)'),
        ])->joinInner(['member' => $this->storage->table(Storage::ITEM)], 'member.group_id = g.group_id', [])
            ->joinInner(['q' => $this->storage->table(Storage::ENTRY)], 'q.entry_id = member.question_id', [])
            ->joinInner(['a' => $this->storage->table(Storage::ENTRY)], 'a.entry_id = member.answer_id', [])
            ->joinLeft(['gv' => $this->storage->table(Storage::GROUP_VALUE)], "gv.group_id = g.group_id AND gv.store_id = $storeId", [])
            ->joinLeft(['qv' => $this->storage->table(Storage::ENTRY_VALUE)], "qv.entry_id = q.entry_id AND qv.store_id = $storeId", [])
            ->joinLeft(['av' => $this->storage->table(Storage::ENTRY_VALUE)], "av.entry_id = a.entry_id AND av.store_id = $storeId", [])
            ->columns([
                'question' => new \Zend_Db_Expr('COALESCE(qv.content, q.content)'),
                'answer' => new \Zend_Db_Expr('COALESCE(av.content, a.content)'),
                'sort_order' => 'member.sort_order',
            ])
            ->where('g.store_id IN (?)', [0, $storeId])
            ->where('q.store_id IN (?)', [0, $storeId])
            ->where('a.store_id IN (?)', [0, $storeId])
            ->where('g.is_active = 1 AND member.is_active = 1')
            ->where("q.kind = 'question' AND q.status = 'active'")
            ->where("a.kind = 'answer' AND a.status = 'active'")
            ->order(['g.sort_order ASC', 'g.group_id ASC', 'member.sort_order ASC', 'q.entry_id ASC', 'a.entry_id ASC']);
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new LocalizedException(__('Could not open the FAQ CSV stream.'));
        }
        try {
            yield $this->line($stream, self::COLUMNS);
            $rows = $db->query($select);
            while ($row = $rows->fetch(\PDO::FETCH_ASSOC)) {
                yield $this->line($stream, [
                    self::escapeCell($row['block_name']),
                    self::escapeCell($row['question']),
                    self::escapeCell($row['answer']),
                    $row['sort_order'],
                    'kramkit-v1',
                ]);
            }
        } finally {
            fclose($stream);
        }
    }

    public static function escapeCell(string $text): string
    {
        return preg_match("/^[']|^[\s\p{Z}]*[=+@\-＝＋＠－]|^[\r\n\t]/u", $text) ? "'" . $text : $text;
    }

    private function record(array $row): array
    {
        $result = [];
        foreach (['block_name' => 255, 'question' => 255, 'answer' => 10000] as $column => $limit) {
            $value = (string) ($row[$column] ?? '');
            if (($row['encoding'] ?? '') === 'kramkit-v1' && str_starts_with($value, "'")) {
                $value = substr($value, 1);
            }
            $result[$column] = Fields::plain($value, $limit);
        }
        return $result + ['sort_order' => Fields::position(($row['sort_order'] ?? '') === '' ? 0 : $row['sort_order'])];
    }

    private function group(int $store, string $title, array &$counts): int
    {
        $db = $this->storage->db();
        $table = $this->storage->table(Storage::GROUP);
        $id = $db->fetchOne($db->select()->from($table, 'group_id')->where('store_id = ?', $store)
            ->where('BINARY title = ?', $title)->order('group_id ASC')->limit(1));
        if ($id !== false) {
            return (int) $id;
        }

        $db->insert($table, ['store_id' => $store, 'title' => $title, 'is_active' => 1]);
        ++$counts['blocks'];
        return (int) $db->lastInsertId($table);
    }

    private function entry(int $store, string $kind, string $content, array &$counts): int
    {
        $db = $this->storage->db();
        $table = $this->storage->table(Storage::ENTRY);
        $id = $db->fetchOne($db->select()->from($table, 'entry_id')->where('store_id = ?', $store)
            ->where('kind = ?', $kind)->where("status = 'active'")->where('BINARY content = ?', $content)
            ->order('entry_id ASC')->limit(1));
        if ($id !== false) {
            return (int) $id;
        }

        $db->insert($table, ['store_id' => $store, 'kind' => $kind, 'content' => $content, 'status' => 'active']);
        ++$counts['entries'];
        return (int) $db->lastInsertId($table);
    }

    private function pair(int $group, int $question, int $answer, int $sort, array &$counts): void
    {
        $db = $this->storage->db();
        $table = $this->storage->table(Storage::ITEM);
        $row = ['group_id' => $group, 'question_id' => $question, 'answer_id' => $answer];
        $select = $db->select()->from($table, 'question_id');
        foreach ($row as $column => $id) {
            $select->where($column . ' = ?', $id);
        }
        if ($db->fetchOne($select) === false) {
            $db->insert($table, $row + ['sort_order' => $sort]);
            ++$counts['pairs'];
        }
    }

    /** @param resource $stream */
    private function line($stream, array $row): string
    {
        ftruncate($stream, 0);
        rewind($stream);
        if (fputcsv($stream, $row, ',', '"', '') === false) {
            throw new LocalizedException(__('Could not write a FAQ CSV row.'));
        }
        rewind($stream);
        return (string) stream_get_contents($stream);
    }
}
