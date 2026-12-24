<?php

declare(strict_types=1);

use KramKit\SeoSuite\Model\Bulk\Job;
use KramKit\SeoSuite\Model\Bulk\PlanCsv;
use KramKit\SeoSuite\Model\Bulk\RepairAccess;
use KramKit\SeoSuite\Model\Bulk\RepairQueue;
use KramKit\SeoSuite\Model\Bulk\RepairStore;
use KramKit\SeoSuite\Model\Bulk\RepairWorker;
use KramKit\SeoSuite\Model\Config;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

function expectQueue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    fwrite(STDERR, "Usage: php Test/Integration/RepairQueue.php MAGENTO_ROOT STORE_CODE\n");
    exit(2);
}
$root = realpath($argv[1]);
expectQueue($root && is_file($root . '/app/bootstrap.php'), 'Use a local Magento Open Source test installation.');
$deployment = require $root . '/app/etc/env.php';
expectQueue(($deployment['MAGE_MODE'] ?? '') === 'developer', 'Use developer mode.');
expectQueue(!empty($deployment['db']['connection']), 'A local database is required.');
foreach ($deployment['db']['connection'] as $connection) {
    $host = parse_url('tcp://' . (string) ($connection['host'] ?? ''), PHP_URL_HOST);
    expectQueue(in_array($host, ['localhost', '127.0.0.1', '[::1]'], true), 'Refusing a nonlocal database.');
}
unset($deployment);
require $root . '/app/bootstrap.php';
$objects = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objects->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$store = $objects->get(StoreManagerInterface::class)->getStore($argv[2]);
$storeId = (int) $store->getId();
expectQueue($storeId > 0 && $store->isActive() && $store->getCode() === $argv[2], 'Select an active store by code.');
$resource = $objects->get(ResourceConnection::class);
$db = $resource->getConnection();
$pages = $resource->getTableName('cms_page');
$links = $resource->getTableName('cms_page_store');
$queue = $objects->get(RepairStore::class);
$scope = new class implements ScopeConfigInterface {
    public function getValue($path = null, $scopeType = 'default', $scopeCode = null)
    {
        return $this->isSetFlag($path, $scopeType, $scopeCode) ? '1' : null;
    }

    public function isSetFlag($path, $scopeType = 'default', $scopeCode = null)
    {
        return in_array($path, ['kramkit_seo/general/enabled', 'kramkit_seo/bulk/enabled'], true);
    }
};
$job = $objects->create(Job::class, ['config' => new Config($scope)]);
$access = new class extends RepairAccess {
    public function __construct()
    {
    }
    public function assertAllowed(int $owner, bool $write): void
    {
    }
};
$worker = $objects->create(RepairWorker::class, ['access' => $access, 'job' => $job]);
$owner = 424242;
$auth = new class extends Session {
    public int $owner = 0;
    public function __construct()
    {
    }

    public function getUser(): DataObject
    {
        return new DataObject(['id' => $this->owner]);
    }
};
$authorization = new class implements AuthorizationInterface {
    public function isAllowed($resource, $privilege = null): bool
    {
        return $resource === 'KramKit_SeoSuite::audit';
    }
};
$admin = new RepairQueue($queue, $auth, $authorization);
$prefix = 'test-' . bin2hex(random_bytes(6)) . '-';
$original = $prefix . 'shared';
$lookup = $db->select()->from($pages, ['page_id', 'meta_title', 'meta_description', 'content_heading'])
    ->where('identifier LIKE ?', $prefix . '%')->order('page_id ASC');
expectQueue(!$db->getTransactionLevel() && !$db->fetchAll($lookup), 'Use a clean fixture scope.');
$read = static fn (): array => $db->fetchAll($lookup);
$progress = static fn (string $key): array => $queue->get($key) ?? throw new RuntimeException('Queue entry missing.');
$drive = static function (string $key, array $end) use ($worker, $progress): array {
    for ($i = 0; $i < 1000; ++$i) {
        $state = $progress($key);
        if (in_array($state['status'], $end, true)) {
            return $state;
        }
        expectQueue(!in_array($state['status'], ['failed', 'paused'], true), 'Worker stopped in ' . $state['status']);
        expectQueue($worker->step($key), 'Worker did not process an active job.');
    }
    throw new RuntimeException('Worker did not finish in the allowed number of batches.');
};
$db->beginTransaction();
try {
    $fixtures = [];
    for ($i = 0; $i < 1053; ++$i) {
        $fixtures[] = [
            'title' => $prefix . $i, 'identifier' => $prefix . $i,
            'is_active' => 1, 'page_layout' => '1column',
            'meta_title' => $original, 'meta_description' => $original, 'content_heading' => $original,
        ];
    }
    $db->insertMultiple($pages, $fixtures);
    $initial = $read();
    expectQueue(count($initial) === 1053, 'Fixture insert failed.');
    $db->insertMultiple($links, array_map(static fn (array $row): array => [
        'page_id' => (int) $row['page_id'], 'store_id' => $storeId,
    ], $initial));
    $input = [
        'type' => 'cms', 'q' => $prefix, 'source' => 'stored',
        'fields' => ['title', 'description', 'h1'], 'strategy' => 'name',
    ];
    $key = $queue->create($owner, $store, $input);
    $first = $progress($key);
    expectQueue($first['status'] === 'scanning', 'Preview should start in scanning.');
    expectQueue($worker->step($key), 'First scanning batch failed.');
    $queue->command($owner, $key, 'pause', true);
    $paused = $progress($key);
    expectQueue($paused['status'] === 'paused', 'Pause did not persist.');
    expectQueue(!$worker->step($key), 'Paused job advanced.');
    expectQueue($read() === $initial, 'Preview modified source pages.');
    $queue->command($owner, $key, 'resume', true);
    $preview = $drive($key, ['preview']);
    expectQueue((int) $preview['items'] === 1052, 'The plan must cover every duplicate after the first.');
    expectQueue($read() === $initial, 'Preview modified source pages.');
    expectQueue(count($queue->rows($key, 1000, 100)) === 52, 'Preview pages after 1000 are missing.');
    $auth->owner = $owner + 1;
    try {
        $admin->progress($key);
        throw new RuntimeException('Another owner could access the run.');
    } catch (LocalizedException $denied) {
        expectQueue($denied->getRawMessage() === 'The SEO template plan ID is invalid.', 'Unexpected access error.');
    }
    $auth->owner = $owner;
    $last = $admin->view($key, 43);
    expectQueue(count($last['rows']) === 2 && $last['progress']['pages'] === 43, 'Last preview page is missing.');
    $csv = (new PlanCsv())->lines($admin->export($key));
    expectQueue(iterator_count($csv) === 3157, 'Expected one CSV header and three changes for each planned page.');
    $queue->command($owner, $key, 'apply', true);
    $drive($key, ['applying']);
    expectQueue($worker->step($key), 'First apply batch failed.');
    $partial = $progress($key);
    expectQueue((int) $partial['applied'] > 0 && (int) $partial['applied'] < 1052, 'Expected a partial checkpoint.');
    $queue->command($owner, $key, 'pause', true);
    expectQueue($progress($key)['status'] === 'paused' && !$worker->step($key), 'Apply pause failed.');
    $queue->command($owner, $key, 'resume', true);
    $done = $drive($key, ['applied']);
    expectQueue((int) $done['applied'] === 1052, 'Application stopped before all rows.');
    $changed = $read();
    foreach (['meta_title', 'meta_description', 'content_heading'] as $field) {
        expectQueue(count(array_unique(array_column($changed, $field))) === 1053, 'Duplicate remains in ' . $field);
    }
    expectQueue($changed[1052]['meta_title'] !== $original, 'Last page was not updated.');
    $queue->command($owner, $key, 'restore', true);
    expectQueue($worker->step($key), 'First restore batch failed.');
    $checkpoint = $progress($key);
    expectQueue($checkpoint['restored'] > 0 && $checkpoint['applied'] > 0, 'Missing restore checkpoint.');
    expectQueue($checkpoint['applied'] + $checkpoint['restored'] === 1052, 'Inconsistent restore count.');
    $queue->command($owner, $key, 'pause', true);
    expectQueue(!$worker->step($key), 'Paused restore advanced.');
    $queue->command($owner, $key, 'restore', true);
    $restored = $drive($key, ['restored']);
    expectQueue((int) $restored['restored'] === 1052, 'Restore stopped before all rows.');
    expectQueue($read() === $initial, 'Restore did not recover all original values.');
    $input['ids'] = implode(',', array_column(array_slice($initial, 0, 100), 'page_id'));
    $partialKey = $queue->create($owner, $store, $input);
    $preview = $drive($partialKey, ['preview']);
    expectQueue($preview['items'] === 100, 'Unselected duplicate should keep the original.');
    $queue->command($owner, $partialKey, 'apply', true);
    $drive($partialKey, ['applying']);
    expectQueue($worker->step($partialKey), 'Partial apply failed.');
    $queue->command($owner, $partialKey, 'pause', true);
    $saved = $progress($partialKey)['applied'];
    expectQueue($saved > 0 && $saved < 100 && $read() !== $initial, 'Test requires a partial write.');
    $queue->command($owner, $partialKey, 'restore', true);
    $undo = $drive($partialKey, ['restored']);
    expectQueue($undo['restored'] === $saved && !$undo['applied'], 'Only committed pages should be restored.');
    expectQueue($read() === $initial, 'Partial rollback did not recover original values.');
    expectQueue($db->getTransactionLevel() === 1, 'Unexpected transaction state.');
} finally {
    $db->rollBack();
}
expectQueue(!$read(), 'Fixture rollback failed.');
expectQueue($queue->get($key) === null && $queue->get($partialKey) === null, 'Queue rollback failed.');
echo "1053 pages previewed, 1052 applied and restored, checkpoints and rollback verified.\n";
