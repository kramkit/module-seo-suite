<?php

declare(strict_types=1);

use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Bulk\Entities;
use KramKit\SeoSuite\Model\Bulk\Job;
use KramKit\SeoSuite\Model\Bulk\RepairAccess;
use KramKit\SeoSuite\Model\Bulk\RepairPlanner;
use KramKit\SeoSuite\Model\Bulk\RepairStore;
use KramKit\SeoSuite\Model\Bulk\RepairWorker;
use KramKit\SeoSuite\Model\Config;
use Magento\Catalog\Model\ResourceModel\Category;
use Magento\Catalog\Model\ResourceModel\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Store\Model\StoreManagerInterface;

function expectRepairs(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    fwrite(STDERR, "Usage: php Test/Integration/Repairs.php MAGENTO_ROOT STORE_CODE\n");
    exit(2);
}

$root = realpath($argv[1]);
expectRepairs($root && is_file($root . '/app/bootstrap.php'), 'Use a local Magento Open Source test installation.');
$deployment = require $root . '/app/etc/env.php';
expectRepairs(($deployment['MAGE_MODE'] ?? '') === 'developer', 'Use developer mode.');
expectRepairs(!empty($deployment['db']['connection']), 'A local database is required.');
foreach ($deployment['db']['connection'] as $connection) {
    $host = parse_url('tcp://' . (string) ($connection['host'] ?? ''), PHP_URL_HOST);
    expectRepairs(in_array($host, ['localhost', '127.0.0.1', '[::1]'], true), 'Refusing a nonlocal database.');
}
unset($deployment);
require $root . '/app/bootstrap.php';
$objects = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objects->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$store = $objects->get(StoreManagerInterface::class)->getStore($argv[2]);
$storeId = (int) $store->getId();
expectRepairs($storeId && $store->isActive() && $store->getCode() === $argv[2], 'Select an active store by code.');
$resource = $objects->get(ResourceConnection::class);
$db = $resource->getConnection();
$entities = $objects->get(Entities::class);
$source = $objects->get(Source::class);
$planner = $objects->get(RepairPlanner::class);
$settings = new class implements ScopeConfigInterface {
    public string $rules = '';

    public function getValue($path = null, $scopeType = 'default', $scopeCode = null)
    {
        if ($path === 'kramkit_seo/general/rules') {
            return $this->rules;
        }
        return $this->isSetFlag($path, $scopeType, $scopeCode) ? '1' : null;
    }

    public function isSetFlag($path, $scopeType = 'default', $scopeCode = null)
    {
        return in_array($path, ['kramkit_seo/general/enabled', 'kramkit_seo/bulk/enabled'], true);
    }
};
$job = $objects->create(Job::class, ['config' => new Config($settings)]);
$testPlanner = $objects->create(RepairPlanner::class, ['config' => new Config($settings)]);
$tables = [];
$targets = [];
$label = 'Shared ' . bin2hex(random_bytes(5));
expectRepairs(!$db->getTransactionLevel(), 'Start with a clean connection.');
$db->beginTransaction();
try {
    foreach (['product' => Product::class, 'category' => Category::class] as $type => $class) {
        $resourceModel = $objects->get($class);
        $link = $resourceModel->getLinkField();
        $candidates = $source->read($store, $type);
        $id = (int) ($candidates->current()['entity_id'] ?? 0);
        expectRepairs($id > 0, 'Use a store view with a visible product and category.');
        $entity = $entities->load($type, $id, $storeId);
        $targets[$type] = $id;
        foreach (['meta_title', 'meta_description', 'kramkit_seo_heading'] as $code) {
            $attribute = $resourceModel->getAttribute($code);
            $table = $attribute->getBackend()->getTable();
            $scope = ['attribute_id' => (int) $attribute->getId(), $link => (int) $entity->getData($link)];
            $where = ['attribute_id = ?' => $scope['attribute_id'], $link . ' = ?' => $scope[$link]];
            $db->delete($table, $where + ['store_id = ?' => $storeId]);
            $db->insertOnDuplicate($table, $scope + ['store_id' => 0, 'value' => $label], ['value']);
            $tables[] = [$table, $where];
        }
    }
    $scopedValues = static function () use ($db, $resource, $targets, $storeId): array {
        $values = [];
        foreach ($targets as $type => $id) {
            foreach (['varchar', 'text', 'int', 'decimal', 'datetime'] as $backend) {
                $table = $resource->getTableName('catalog_' . $type . '_entity_' . $backend);
                $values[$table] = $db->fetchPairs($db->select()->from($table, ['attribute_id', 'value'])
                    ->where('entity_id = ?', $id)->where('store_id = ?', $storeId)->order('attribute_id ASC'));
            }
        }
        return $values;
    };
    $initial = $scopedValues();
    $options = ['source' => 'stored', 'strategy' => 'name', 'fields' => ['title', 'description', 'h1']];
    $plan = $planner->preview($store, $options + ['targets' => 'product:' . $targets['product']]);
    expectRepairs(count($plan['rows']) === 1 && $plan['rows'][0]['type'] === 'product', 'Selection failed.');
    expectRepairs(count($plan['rows'][0]['after']) === 3, 'Expected all three metadata fields.');
    expectRepairs($plan['rows'][0]['before']['title'] === ['value' => $label, 'local' => false], 'Expected inheritance.');
    $settings->rules = json_encode([['title' => $label]], JSON_THROW_ON_ERROR);
    $effective = ['source' => 'effective', 'fields' => ['title'], 'targets' => 'product:' . $targets['product']] + $options;
    $protected = $testPlanner->preview($store, $effective);
    expectRepairs(!$protected['rows'] && $protected['repair']['skipped'] === 1, 'A replacement rule must be protected.');
    $settings->rules = '';
    $effectivePlan = $testPlanner->preview($store, $effective);
    expectRepairs(count($effectivePlan['rows']) === 1, 'Effective duplicate was missed.');
    $result = $job->apply($store, $plan, false, fn () => $planner->verify($store, $plan));
    expectRepairs($result['changed'] === 1, 'Expected one product edit.');
    $after = $planner->preview($store, $options + ['targets' => 'product:' . $targets['product']]);
    expectRepairs(!$after['rows'], 'Duplicate remains after applying the plan.');
    $job->apply($store, $plan, true, static function (): void {
    });
    $planner->verify($store, $plan);
    $plan = $planner->preview($store, $options + ['targets' => 'category:' . $targets['category']]);
    expectRepairs(count($plan['rows'][0]['after']) === 3, 'Expected all category fields.');
    expectRepairs(count($plan['rows']) === 1 && $plan['rows'][0]['type'] === 'category', 'Category preview failed.');
    $job->apply($store, $plan, false, fn () => $planner->verify($store, $plan));
    $job->apply($store, $plan, true, static function (): void {
    });
    $planner->verify($store, $plan);
    $queue = $objects->get(RepairStore::class);
    $access = new class extends RepairAccess {
        public function __construct()
        {
        }
        public function assertAllowed(int $owner, bool $write): void
        {
        }
    };
    $worker = $objects->create(RepairWorker::class, ['access' => $access, 'job' => $job]);
    foreach ($targets as $type => $id) {
        $key = $queue->create(424242, $store, $options + ['targets' => $type . ':' . $id]);
        foreach (['preview', 'applied', 'restored'] as $status) {
            if ($status !== 'preview') {
                $queue->command(424242, $key, $status === 'applied' ? 'apply' : 'restore', true);
            }
            while ($worker->step($key)) {
                expectRepairs($queue->get($key)['revision'] < 1000, 'Worker did not finish.');
            }
            $run = $queue->get($key);
            expectRepairs($run['status'] === $status && $run['items'] === 1, 'Unexpected repair state for ' . $type);
            expectRepairs(($scopedValues() === $initial) === ($status !== 'applied'), 'Unexpected store overrides.');
        }
    }
    foreach ($tables as [$table, $where]) {
        $query = $db->select()->from($table, 'value_id')->where('store_id = ?', $storeId);
        foreach ($where as $condition => $value) {
            $query->where($condition, $value);
        }
        expectRepairs(!$db->fetchOne($query), 'An inherited field retained a local row.');
    }
    expectRepairs($scopedValues() === $initial, 'Unexpected changes to store attributes.');
    expectRepairs($db->getTransactionLevel() === 1, 'Unexpected transaction state.');
} finally {
    $db->rollBack();
}
foreach ($targets as $type => $id) {
    $entity = $entities->load($type, $id, $storeId);
    expectRepairs($entity->getMetaTitle() !== $label, 'Fixture rollback failed.');
}
echo "Product and category selection, application, inheritance restoration and rollback passed.\n";
