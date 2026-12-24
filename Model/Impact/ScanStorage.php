<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Impact;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

final class ScanStorage
{
    private const PAGE = 20;
    private const LIFETIME = 3600;

    private readonly string $scans;
    private readonly string $values;

    public function __construct(private readonly ResourceConnection $resources)
    {
        $this->scans = $resources->getTableName('kramkit_seo_impact_scan');
        $this->values = $resources->getTableName('kramkit_seo_impact_value');
    }

    private function db(): AdapterInterface
    {
        return $this->resources->getConnection();
    }

    public function start(int $owner, int $store, string $signature): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db()->insert($this->scans, [
            'scan_token' => hash('sha256', $token),
            'user_id' => $owner,
            'store_id' => $store,
            'signature' => $signature,
            'expires_at' => gmdate('Y-m-d H:i:s', time() + self::LIFETIME),
        ]);
        return $token;
    }

    public function find(int $owner, int $store, string $token, string $signature): array
    {
        $db = $this->db();
        $row = $db->fetchRow($db->select()->from($this->scans)
            ->where('scan_token = ?', hash('sha256', $token))
            ->where('user_id = ?', $owner)
            ->where('store_id = ?', $store)
            ->where('signature = ?', $signature)
            ->where('expires_at > ?', gmdate('Y-m-d H:i:s')));
        if (!$row) {
            throw new ScanExpired();
        }
        return $row;
    }

    /** Advance the cursor and persist one whole chunk together. Only one concurrent request can win. */
    public function advance(array $scan, int $section, int $cursor, int $checked, array $values, bool $done): void
    {
        $id = (int) $scan['scan_id'];
        $db = $this->db();
        $db->beginTransaction();
        try {
            $count = $db->update($this->scans, [
                'section' => $section, 'cursor_id' => $cursor, 'checked' => $checked,
                'expires_at' => gmdate('Y-m-d H:i:s', time() + self::LIFETIME),
            ], [
                'scan_id = ?' => $id,
                'section = ?' => (int) $scan['section'],
                'cursor_id = ?' => (int) $scan['cursor_id'],
            ]);
            if ($count !== 1) {
                throw new ScanExpired();
            }
            foreach (array_chunk($values, 100) as $chunk) {
                $db->insertMultiple($this->values, $chunk);
            }
            if ($done) {
                // A grouped derived table gives every member, including the first, the same count.
                $table = $db->quoteIdentifier($this->values);
                $db->query(
                    "UPDATE $table AS v INNER JOIN (
                        SELECT field_name, digest, COUNT(*) AS hits FROM $table
                        WHERE scan_id = ? GROUP BY field_name, digest HAVING COUNT(*) > 1
                    ) AS g ON v.field_name = g.field_name AND v.digest = g.digest
                    SET v.group_size = g.hits WHERE v.scan_id = ?",
                    [$id, $id]
                );
            }
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    public function cancel(int $owner, int $store, string $token): void
    {
        $this->db()->delete($this->scans, [
            'scan_token = ?' => hash('sha256', $token), 'user_id = ?' => $owner, 'store_id = ?' => $store,
        ]);
    }

    public function purge(): void
    {
        $this->db()->delete($this->scans, ['expires_at <= ?' => gmdate('Y-m-d H:i:s')]);
    }

    public function totals(int $scanId): array
    {
        $totals = array_fill_keys(array_keys(Comparison::FIELDS), ['groups' => 0, 'pages' => 0]);
        $db = $this->db();
        $rows = $db->fetchAll($db->select()->from($this->values, [
            'field_name', 'clusters' => new \Zend_Db_Expr('COUNT(DISTINCT digest)'),
            'pages' => new \Zend_Db_Expr('COUNT(*)'),
        ])->where('scan_id = ?', $scanId)->where('group_size > 1')->group('field_name'));
        foreach ($rows as $row) {
            $totals[$row['field_name']] = ['groups' => (int) $row['clusters'], 'pages' => (int) $row['pages']];
        }
        return $totals;
    }

    public function groups(int $scanId, string $field, int $offset): array
    {
        $db = $this->db();
        $rows = $db->fetchAll($db->select()->from($this->values, [
            'digest', 'group_size', 'value' => new \Zend_Db_Expr('MIN(sample)'),
        ])->where('scan_id = ?', $scanId)->where('field_name = ?', $field)->where('group_size > 1')
            ->group(['digest', 'group_size'])->order(['group_size DESC', 'digest ASC'])->limit(self::PAGE + 1, $offset));
        $groups = [];
        foreach (array_slice($rows, 0, self::PAGE) as $row) {
            $groups[] = ['group' => $row['digest'], 'count' => (int) $row['group_size'], 'value' => $row['value']];
        }
        return ['groups' => $groups, 'more' => count($rows) > self::PAGE];
    }

    public function members(int $scanId, string $field, string $group, int $offset, int $limit = self::PAGE): array
    {
        $db = $this->db();
        $rows = $db->fetchAll($db->select()->from($this->values, [
            'type' => 'entity_type', 'id' => 'entity_id', 'path' => 'request_path',
        ])->where('scan_id = ?', $scanId)->where('field_name = ?', $field)->where('digest = ?', $group)
            ->where('group_size > 1')->order(['entity_type ASC', 'entity_id ASC'])->limit($limit + 1, $offset));
        $members = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $members[] = ['type' => $row['type'], 'id' => (int) $row['id'], 'path' => $row['path']];
        }
        return ['members' => $members, 'more' => count($rows) > $limit];
    }

    /** Fetch counts in one query and only fetch representative peers once per distinct group. */
    public function annotate(int $scanId, string $type, array $rows): array
    {
        if (!$rows) {
            return [];
        }
        $db = $this->db();
        $matches = $db->fetchAll($db->select()->from($this->values, [
            'entity_id', 'field_name', 'digest', 'group_size',
        ])->where('scan_id = ?', $scanId)->where('entity_type = ?', $type)
            ->where('entity_id IN (?)', array_column($rows, 'id')));
        $index = $peers = [];
        foreach ($matches as $match) {
            $index[$match['entity_id']][$match['field_name']] = $match;
        }
        foreach ($rows as $position => $row) {
            $id = $row['id'];
            $related = [];
            foreach (array_keys(Comparison::FIELDS) as $field) {
                $match = $index[$id][$field] ?? null;
                $key = Comparison::digest($scanId, $field, $row['after'][$field]);
                if ($key !== ($match['digest'] ?? null)) {
                    throw new ScanExpired();
                }
                if (!$match || (int) $match['group_size'] < 2) {
                    continue;
                }
                $peers[$key] ??= $this->members($scanId, $field, $key, 0, 4)['members'];
                $others = array_filter(
                    $peers[$key],
                    static fn (array $peer) => $peer['type'] !== $type || $peer['id'] !== $id
                );
                $related[$field] = [
                    'group' => $key, 'count' => (int) $match['group_size'],
                    'peers' => array_slice(array_values($others), 0, 3),
                ];
            }
            $rows[$position] = Comparison::annotate($row, $related, $type);
        }
        return $rows;
    }

    /** Keyset traversal for complete catalog exports, with bounded client memory. */
    public function duplicates(int $scanId): \Generator
    {
        $db = $this->db();
        $cursor = null;
        do {
            $query = $db->select()->from($this->values, [
                'entity_type', 'entity_id', 'field_name', 'request_path', 'digest', 'group_size', 'sample',
            ])->where('scan_id = ?', $scanId)->where('group_size > 1')
                ->order(['entity_type ASC', 'entity_id ASC', 'field_name ASC'])->limit(500);
            if ($cursor !== null) {
                $query->where(
                    '(entity_type, entity_id, field_name) > (' . $db->quote($cursor['entity_type']) . ','
                    . (int) $cursor['entity_id'] . ',' . $db->quote($cursor['field_name']) . ')'
                );
            }
            $rows = $db->fetchAll($query);
            foreach ($rows as $cursor) {
                yield [
                    'type' => $cursor['entity_type'], 'id' => (int) $cursor['entity_id'],
                    'path' => $cursor['request_path'], 'field' => $cursor['field_name'],
                    'group' => $cursor['digest'], 'count' => (int) $cursor['group_size'], 'value' => $cursor['sample'],
                ];
            }
        } while (count($rows) === 500);
    }
}
