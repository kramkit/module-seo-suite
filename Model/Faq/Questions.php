<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;

class Questions
{
    public const LANDING_SIZE = 25;
    private const PAGE_QUESTIONS = 100;

    public function __construct(
        private readonly Storage $storage,
        private readonly Config $config,
        private readonly Settings $settings,
        private readonly CacheInterface $cache
    ) {
    }

    public function enabled(int $storeId): bool
    {
        return $storeId > 0 && $this->config->enabled($storeId) && $this->config->flag('faq/enabled', $storeId);
    }

    public function feature(string $feature, int $storeId): bool
    {
        return $this->enabled($storeId) && $this->config->flag('faq/' . $feature, $storeId);
    }

    public function forPage(int $storeId, string $type, int $entityId, string $path): array
    {
        if (!$this->enabled($storeId)) {
            return [];
        }
        $type = match ($type) {
            'home' => 'cms',
            'filtered' => 'category',
            default => $type,
        };
        $lifetime = $this->settings->cacheLifetime($storeId);
        $cacheId = 'kramkit_faq_page_' . hash('sha256', $storeId . '|' . $type . '|' . $entityId . '|' . $path);
        if ($lifetime > 0) {
            $cached = $this->cache->load($cacheId);
            $rows = is_string($cached) ? json_decode($cached, true) : null;
            if (is_array($rows)) {
                return $rows;
            }
        }

        $db = $this->storage->db();
        $conditions = [];
        if (in_array($type, Fields::TYPES, true) && $entityId > 0) {
            $conditions[] = $db->quoteInto(
                '(' . $db->quoteInto('t.target_type = ?', $type) . ' AND t.target_value = ?)',
                (string) $entityId
            );
        }
        try {
            $conditions[] = $db->quoteInto("(t.target_type = 'path' AND BINARY t.target_value = ?)", Fields::path($path));
        } catch (LocalizedException) {
            // A rewritten entity can still have direct FAQ assignments.
        }
        if ($conditions === []) {
            return [];
        }

        $matched = $db->select()->from(['t' => $this->storage->table(Storage::TARGET)], [])
            ->where('(' . implode(' OR ', $conditions) . ')')
            ->where('t.store_id IN (?)', [0, $storeId]);
        $overrides = $db->select()->from(['local_target' => $this->storage->table(Storage::TARGET)], [
            new \Zend_Db_Expr('1'),
        ])->where('local_target.store_id = ?', $storeId)
            ->where('local_target.target_type = t.target_type')
            ->where('local_target.target_value = t.target_value');
        $matched->where('t.store_id > 0 OR NOT EXISTS (' . $overrides->assemble() . ')');
        $query = $this->visible($storeId)->exists($matched, 't.group_id = g.group_id');
        $rows = $this->page($query, '', 1, self::PAGE_QUESTIONS)['questions'];
        if ($lifetime > 0) {
            $this->cache->save(json_encode($rows, JSON_THROW_ON_ERROR), $cacheId, [Storage::CACHE_TAG], $lifetime);
        }

        return $rows;
    }

    public function forBlock(int $storeId, int $groupId): array
    {
        return $this->enabled($storeId) ? $this->page(
            $this->visible($storeId)->where('g.group_id = ?', $groupId),
            '',
            1,
            self::PAGE_QUESTIONS
        )['questions'] : [];
    }

    /** @return array{questions: list<array>, has_next: bool} */
    public function landing(int $storeId, string $search, int $group, int $page): array
    {
        if (!$this->feature('landing', $storeId)) {
            return ['questions' => [], 'has_next' => false];
        }
        $query = $this->visible($storeId)->where('g.on_landing = ?', 1);
        if ($group > 0) {
            $query->where('g.group_id = ?', $group);
        }
        $search = $this->feature('search', $storeId) ? $search : '';
        return $this->page($query, $search, $page, self::LANDING_SIZE);
    }

    public function landingGroups(int $storeId): array
    {
        if (!$this->feature('landing', $storeId)) {
            return [];
        }
        $query = $this->visible($storeId)->where('g.on_landing = ?', 1)
            ->columns([
                'group_id' => 'g.group_id',
                'title' => new \Zend_Db_Expr('COALESCE(gv.title, g.title)'),
                'sort_order' => 'g.sort_order',
            ])
            ->distinct(true)
            ->order(['g.sort_order ASC', 'g.group_id ASC']);
        return $this->storage->db()->fetchAll($query);
    }

    public function canVote(int $storeId, int $answerId): bool
    {
        if (!$this->feature('votes', $storeId)) {
            return false;
        }

        $select = $this->visible($storeId)->columns('a.entry_id')->where('a.entry_id = ?', $answerId)->limit(1);
        return $this->storage->db()->fetchOne($select) !== false;
    }

    public static function schema(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        return [
            '@type' => 'FAQPage',
            'mainEntity' => array_values(array_map(static fn (array $row): array => [
                '@type' => 'Question',
                'name' => $row['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $row['answer']],
            ], $rows)),
        ];
    }

    private function visible(int $storeId): Select
    {
        $db = $this->storage->db();
        return $db->select()->from(['g' => $this->storage->table(Storage::GROUP)], [])
            ->joinInner(['item' => $this->storage->table(Storage::ITEM)], 'item.group_id = g.group_id', [])
            ->joinInner(['q' => $this->storage->table(Storage::ENTRY)], 'q.entry_id = item.question_id', [])
            ->joinInner(['a' => $this->storage->table(Storage::ENTRY)], 'a.entry_id = item.answer_id', [])
            ->joinLeft(['gv' => $this->storage->table(Storage::GROUP_VALUE)], "gv.group_id = g.group_id AND gv.store_id = $storeId", [])
            ->joinLeft(['qv' => $this->storage->table(Storage::ENTRY_VALUE)], "qv.entry_id = q.entry_id AND qv.store_id = $storeId", [])
            ->joinLeft(['av' => $this->storage->table(Storage::ENTRY_VALUE)], "av.entry_id = a.entry_id AND av.store_id = $storeId", [])
            ->where('g.store_id IN (?)', [0, $storeId])
            ->where('q.store_id IN (?)', [0, $storeId])
            ->where('a.store_id IN (?)', [0, $storeId])
            ->where('g.is_active = 1 AND item.is_active = 1')
            ->where("q.kind = 'question' AND q.status = 'active'")
            ->where("a.kind = 'answer' AND a.status = 'active'");
    }

    private function page(Select $source, string $search, int $page, int $size): array
    {
        $db = $this->storage->db();
        $selection = clone $source;
        if ($search !== '') {
            $selection->where(
                $db->quoteInto('(LOCATE(?, COALESCE(qv.content, q.content)) > 0', $search)
                . $db->quoteInto(' OR LOCATE(?, COALESCE(av.content, a.content)) > 0)', $search)
            );
        }
        $position = "MIN(CONCAT(LPAD(g.sort_order, 5, '0'), LPAD(item.sort_order, 5, '0')))";
        $hits = $db->fetchCol($selection->columns([
            'id' => 'q.entry_id', 'position' => new \Zend_Db_Expr($position),
        ])->group('q.entry_id')->order(['position ASC', 'q.entry_id ASC'])
            ->limit($size + 1, (max(1, $page) - 1) * $size));
        if ($hits === []) {
            return ['questions' => [], 'has_next' => false];
        }

        $ids = array_slice($hits, 0, $size);
        $source->columns([
            'question_id' => 'q.entry_id',
            'answer_id' => 'a.entry_id',
            'question' => new \Zend_Db_Expr('COALESCE(qv.content, q.content)'),
            'answer' => new \Zend_Db_Expr('COALESCE(av.content, a.content)'),
            'group_title' => new \Zend_Db_Expr('COALESCE(gv.title, g.title)'),
        ])->where('q.entry_id IN (?)', $ids)
            ->order(['g.sort_order ASC', 'item.sort_order ASC', 'g.group_id ASC', 'item.answer_id ASC']);

        $questions = self::aggregate($db->fetchAll($source), $ids);
        return ['questions' => $questions, 'has_next' => count($hits) > $size];
    }

    /** @param list<int|string> $ids */
    public static function aggregate(array $rows, array $ids): array
    {
        $entries = [];
        foreach ($rows as $row) {
            $id = (int) $row['question_id'];
            if (!isset($entries[$id])) {
                $entries[$id] = [
                    'question_id' => $id, 'question' => $row['question'],
                    'group_title' => $row['group_title'], 'answers' => [],
                ];
            }
            $entries[$id]['answers'][(int) $row['answer_id']] ??= [
                'id' => (int) $row['answer_id'], 'text' => $row['answer'],
            ];
        }

        $result = [];
        foreach ($ids as $id) {
            if (!isset($entries[$id])) {
                continue;
            }
            $entry = $entries[$id];
            $key = self::textKey($entry['question']);
            if (!isset($result[$key])) {
                $result[$key] = $entry;
                $result[$key]['answers'] = [];
            }
            foreach ($entry['answers'] as $answer) {
                $result[$key]['answers'][self::textKey($answer['text'])] ??= $answer;
            }
        }

        foreach ($result as &$entry) {
            $entry['answers'] = array_values($entry['answers']);
            $entry['answer'] = implode("\n\n", array_column($entry['answers'], 'text'));
        }
        unset($entry);
        return array_values($result);
    }

    private static function textKey(string $text): string
    {
        $text = trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $text));
        return hash('sha256', mb_convert_case($text, MB_CASE_FOLD, 'UTF-8'));
    }
}
