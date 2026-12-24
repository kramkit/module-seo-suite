<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Link;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

final class RetiredPaths
{
    private const PAGE_SIZE = 25;

    public function __construct(
        private readonly ResourceConnection $resources,
        private readonly StoreManagerInterface $stores,
        private readonly StorePath $paths,
        private readonly DeletedRedirects $redirects
    ) {
    }

    /** @return array{rows: array, page: int, pages: int, total: int} */
    public function browse(int $store, string $state, string $query, int $page): array
    {
        $db = $this->resources->getConnection();
        $now = gmdate('Y-m-d H:i:s');
        $select = $db->select()->from($this->resources->getTableName(DeletedRedirects::TABLE));
        if ($store > 0) {
            $select->where('store_id = ?', $store);
        }
        if ($query !== '') {
            $select->where('LOCATE(?, request_path) > 0', ltrim($query, '/'));
        }
        if ($state === 'expired') {
            $select->where('expires_at <= ?', $now);
        } elseif ($state === 'enabled' || $state === 'disabled') {
            $select->where('is_active = ?', (int) ($state === 'enabled'))
                ->where('expires_at > ?', $now);
        }

        $count = (clone $select)->reset('columns')->columns(new \Zend_Db_Expr('COUNT(*)'));
        $total = (int) $db->fetchOne($count);
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $pages);
        $select->order(['store_id ASC', 'request_path ASC'])->limitPage($page, self::PAGE_SIZE);
        return ['rows' => $db->fetchAll($select), 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    public function record(int $store, string $source): array
    {
        if ($store < 1 || $source === '' || strlen($source) > 255 || !$this->paths->isPublic('/' . $source)) {
            throw new LocalizedException(__('Select an existing retired URL.'));
        }
        $this->stores->getStore($store);
        $db = $this->resources->getConnection();
        $row = $db->fetchRow(
            $db->select()->from($this->resources->getTableName(DeletedRedirects::TABLE))
                ->where('store_id = ?', $store)
                ->where('request_path = ?', $source)
        );
        if (!$row || $row['request_path'] !== $source) {
            throw new LocalizedException(__('This retired URL no longer exists.'));
        }

        return $row;
    }

    public function change(array $row, string $revision, bool $enabled, int $category): void
    {
        if ($category > 0 && ($enabled || $category !== (int) $row['override_category_id'])) {
            $target = $this->redirects->categoryTarget('/' . $row['request_path'], $category, (int) $row['store_id']);
            if ($target === null) {
                throw new LocalizedException(__('Choose a different active category in this store view.'));
            }
        }

        $changed = $this->resources->getConnection()->update(
            $this->resources->getTableName(DeletedRedirects::TABLE),
            [
                'is_active' => (int) $enabled,
                'override_category_id' => $category,
                'revision' => bin2hex(random_bytes(16)),
            ],
            $this->where($row, $revision)
        );
        $this->assertChanged($changed);
    }

    public function remove(array $row, string $revision): void
    {
        $this->assertChanged($this->resources->getConnection()->delete(
            $this->resources->getTableName(DeletedRedirects::TABLE),
            $this->where($row, $revision)
        ));
    }

    private function where(array $row, string $revision): array
    {
        return [
            'store_id = ?' => (int) $row['store_id'],
            'request_path = ?' => $row['request_path'],
            'revision = ?' => $revision,
        ];
    }

    private function assertChanged(int $count): void
    {
        if ($count !== 1) {
            throw new LocalizedException(__('This retired URL changed. Reopen it before making another edit.'));
        }
    }
}
