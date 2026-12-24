<?php

declare(strict_types=1);

use KramKit\SeoSuite\Model\Audit\Report;
use KramKit\SeoSuite\Model\Audit\Snapshot;
use KramKit\SeoSuite\Model\Impact\Preview;
use KramKit\SeoSuite\Model\Impact\ScanExpired;
use KramKit\SeoSuite\Model\Impact\Scanner;
use KramKit\SeoSuite\Model\Impact\ScanStorage;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Store\Model\StoreManagerInterface;

function expectImpact(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    fwrite(STDERR, "Usage: php Test/Integration/Impact.php MAGENTO_ROOT STORE_CODE\n");
    exit(2);
}

$root = realpath($argv[1]);
expectImpact($root && is_file($root . '/app/bootstrap.php'), 'Use a local Magento Open Source test installation.');
$deployment = require $root . '/app/etc/env.php';
expectImpact(($deployment['MAGE_MODE'] ?? '') === 'developer', 'Use developer mode.');
expectImpact(!empty($deployment['db']['connection']), 'A local database is required.');
foreach ($deployment['db']['connection'] as $connection) {
    $host = parse_url('tcp://' . (string) ($connection['host'] ?? ''), PHP_URL_HOST);
    expectImpact(in_array($host, ['localhost', '127.0.0.1', '[::1]'], true), 'Refusing a nonlocal database.');
}
unset($deployment);
require $root . '/app/bootstrap.php';
$objects = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objects->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$store = $objects->get(StoreManagerInterface::class)->getStore($argv[2]);
$storeId = (int) $store->getId();
expectImpact($storeId && $store->isActive() && $store->getCode() === $argv[2], 'Select an active store by code.');
$resource = $objects->get(ResourceConnection::class);
$db = $resource->getConnection();
$pages = $resource->getTableName('cms_page');
$links = $resource->getTableName('cms_page_store');
$scans = $resource->getTableName('kramkit_seo_impact_scan');
$values = $resource->getTableName('kramkit_seo_impact_value');
$scanner = $objects->get(Scanner::class);
$storage = $objects->get(ScanStorage::class);
$preview = $objects->get(Preview::class);
$snapshot = $objects->get(Snapshot::class);
$report = $objects->get(Report::class);
$before = $snapshot->forStore($store);
$prefix = 'test-' . bin2hex(random_bytes(6)) . '-';
$lookup = $db->select()->from($pages, ['page_id'])->where('identifier LIKE ?', $prefix . '%')->order('page_id');
expectImpact(!$db->getTransactionLevel() && !$db->fetchCol($lookup), 'Use a clean fixture scope.');
$db->beginTransaction();
try {
    $rows = [];
    for ($i = 0; $i < 530; ++$i) {
        $rows[] = [
            'title' => $prefix . $i,
            'identifier' => $prefix . $i,
            'is_active' => 1,
            'page_layout' => '1column',
            'meta_title' => $prefix . ($i === 529 ? 0 : $i),
            'content_heading' => $prefix . intdiv($i, 2),
        ];
    }
    $db->insertMultiple($pages, $rows);
    $ids = array_map('intval', $db->fetchCol($lookup));
    expectImpact(count($ids) === 530, 'Fixture insert failed.');
    $db->insertMultiple($links, array_map(fn ($id) => ['page_id' => $id, 'store_id' => $storeId], $ids));
    $after = $snapshot->forStore($store);
    expectImpact($after['count'] === $before['count'] + 530, 'Overview incomplete.');
    $filters = $report->filters(['type' => 'cms', 'issue' => 'duplicate', 'field' => 'meta_title', 'q' => $prefix]);
    $matches = iterator_to_array($report->rows($store, $filters), false);
    expectImpact(array_column($matches, 'entity_id') === [$ids[0], $ids[529]], 'Stored group incomplete.');

    $proposals = [[
        'type' => 'cms', 'ids' => [$ids[0], $ids[529]], 'title' => $prefix . 'pair',
    ], [
        'type' => 'cms', 'description' => $prefix . 'shared', 'h1' => '{name}',
    ]];
    for ($i = 0; $i < 25; ++$i) {
        $proposals[] = [
            'type' => 'cms', 'ids' => [$ids[$i], $ids[$i + 500]], 'priority' => 10, 'h1' => $prefix . 'pair-' . $i,
        ];
    }
    $draft = json_encode($proposals, JSON_THROW_ON_ERROR);
    $owner = 42;
    $token = $scanner->start($owner, $storeId, $draft)['token'];
    $steps = 0;
    do {
        $progress = $scanner->step($owner, $storeId, $draft, $token);
        ++$steps;
    } while (!$progress['done']);
    expectImpact($steps >= 7 && $progress['checked'] === $after['count'], 'Incomplete catalog scan.');
    $scan = $scanner->ready($owner, $storeId, $draft, $token);
    $scanId = (int) $scan['scan_id'];
    foreach ([$ids[0] => $ids[529], $ids[529] => $ids[0]] as $id => $peer) {
        $page = $preview->run($storeId, 'cms', (string) $id, $draft, 0, 1, $scan);
        expectImpact(($page['rows'][0]['duplicates'] ?? []) === [$peer], 'Cross-chunk peer missing.');
    }
    $group = $page['rows'][0]['matches']['description'];
    $seen = [];
    do {
        $slice = $storage->members($scanId, 'description', $group['group'], count($seen));
        array_push($seen, ...array_column($slice['members'], 'id'));
    } while ($slice['more']);
    expectImpact(count($seen) === $group['count'] && !array_diff($ids, $seen), 'Group pagination incomplete.');
    $groups = [];
    do {
        $slice = $storage->groups($scanId, 'h1', count($groups));
        array_push($groups, ...array_column($slice['groups'], 'group'));
    } while ($slice['more']);
    expectImpact(count($groups) >= 25 && count(array_unique($groups)) === $page['totals']['h1']['groups'], 'Group list incomplete.');
    $exported = [];
    foreach ($storage->duplicates($scanId) as $record) {
        $key = implode('/', [$record['type'], $record['id'], $record['field']]);
        expectImpact(!isset($exported[$key]), 'Export repeated a row.');
        $exported[$key] = true;
    }
    $totals = array_sum(array_column($page['totals'], 'pages'));
    expectImpact($totals >= 582 && count($exported) === $totals, 'Export incomplete.');
    $storage->cancel($owner + 1, $storeId, $token);
    $scanner->ready($owner, $storeId, $draft, $token);
    try {
        $scanner->ready($owner + 1, $storeId, $draft, $token);
        throw new RuntimeException('Scan exposed across users.');
    } catch (ScanExpired) {
    }
    $db->update($scans, ['expires_at' => '2000-01-01 00:00:00'], ['scan_id = ?' => $scanId]);
    $storage->purge();
    foreach ([$scans, $values] as $table) {
        expectImpact(!$db->fetchOne($db->select()->from($table, ['scan_id'])->where('scan_id = ?', $scanId)), 'Expired data retained.');
    }
    expectImpact($db->getTransactionLevel() === 1, 'Unexpected transaction state.');
} finally {
    $db->rollBack();
}
expectImpact(!$db->fetchCol($lookup), 'Fixture rollback failed.');
printf("Checked %d pages in %d steps, exported %d members, fixture rollback verified.\n", $after['count'], $steps, $totals);
