<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

final class RepairHistory
{
    private readonly string $table;

    public function __construct(private readonly ResourceConnection $resource, private readonly Session $auth)
    {
        $this->table = $resource->getTableName('kramkit_seo_repair_run');
    }

    public function register(string $key, array $plan): void
    {
        $this->resource->getConnection()->insert($this->table, [
            'plan_key' => $key,
            'user_id' => $this->owner(),
            'store_id' => $plan['store_id'],
            'status' => 'preview',
            'items' => count($plan['rows']),
            'fingerprint' => $this->fingerprint($plan),
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    public function state(string $planKey): string
    {
        $db = $this->resource->getConnection();
        return (string) $db->fetchOne($db->select()->from($this->table, 'status')
            ->where('user_id = ?', $this->owner())->where('plan_key = ?', $planKey));
    }

    public function recent(): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->table, [
            'plan_key', 'store_id', 'status', 'items', 'updated_at',
        ])->where('user_id = ?', $this->owner())->order(['updated_at DESC', 'plan_key DESC'])->limit(10));
    }

    /** This transition commits or rolls back in the same transaction as the catalog changes. */
    public function transition(string $key, array $plan, bool $restore): void
    {
        $db = $this->resource->getConnection();
        if (!$db->getTransactionLevel() || $db->update($this->table, [
            'status' => $restore ? 'restored' : 'applied',
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ], [
            'plan_key = ?' => $key,
            'user_id = ?' => $this->owner(),
            'store_id = ?' => $plan['store_id'],
            'fingerprint = ?' => $this->fingerprint($plan),
            'status = ?' => $restore ? 'applied' : 'preview',
        ]) !== 1) {
            throw new LocalizedException(__('This repair plan has changed. Reopen the plan before continuing.'));
        }
    }

    private function owner(): int
    {
        $owner = (int) $this->auth->getUser()?->getId();
        if ($owner < 1) {
            throw new LocalizedException(__('Sign in to access SEO template plans.'));
        }
        return $owner;
    }

    private function fingerprint(array $plan): string
    {
        return hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
    }
}
