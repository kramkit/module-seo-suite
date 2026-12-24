<?php

declare(strict_types=1);

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Draft\Catalog;
use KramKit\SeoSuite\Model\Draft\Client;
use KramKit\SeoSuite\Model\Draft\Queue;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\Initial;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    fwrite(STDERR, "Usage: php Test/Integration/Drafts.php <local Magento root>\n");
    exit(2);
}

function assertDrafts(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function loopbackDraftsHost(string $host): bool
{
    $host = strtolower(trim($host, '[]'));
    if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        return true;
    }
    foreach (file('/etc/hosts', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $row) {
        $fields = preg_split('/\s+/', strtolower(trim(explode('#', $row, 2)[0])));
        if (in_array($fields[0], ['127.0.0.1', '::1'], true) && in_array($host, array_slice($fields, 1), true)) {
            return true;
        }
    }
    return false;
}

try {
    $root = realpath($argv[1]);
    assertDrafts($root !== false && is_file($root . '/app/bootstrap.php'), 'A local Magento root is required.');
    $deployment = require $root . '/app/etc/env.php';
    assertDrafts(strtolower($deployment['MAGE_MODE'] ?? '') !== 'production', 'Refusing production-mode Magento.');
    foreach ($deployment['db']['connection'] ?? [] as $connection) {
        $host = parse_url('tcp://' . ($connection['host'] ?? ''), PHP_URL_HOST);
        assertDrafts(is_string($host) && loopbackDraftsHost($host), 'Refusing a non-local database.');
    }
    unset($deployment);

    require $root . '/app/bootstrap.php';
    $objects = Bootstrap::create(BP, $_SERVER)->getObjectManager();
    $objects->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);

    $storeId = 1;
    $stores = $objects->get(StoreManagerInterface::class);
    assertDrafts((bool) $stores->getStore($storeId)->getIsActive(), 'Store 1 must be an active fixture.');
    $stores->setCurrentStore(0);

    $metadata = $objects->get(Initial::class)->getMetadata();
    foreach (['openai_key', 'gemini_key'] as $key) {
        assertDrafts(
            ($metadata[Config::PREFIX . 'draft/' . $key]['backendModel'] ?? null) === Encrypted::class,
            'Draft API key must have encrypted runtime config metadata.'
        );
    }

    $scope = new class implements ScopeConfigInterface {
        public array $values = [
            'kramkit_seo/general/enabled' => '1',
            'kramkit_seo/draft/enabled' => '1',
            'kramkit_seo/draft/provider' => 'openai',
            'kramkit_seo/draft/model' => 'fixture-model',
            'kramkit_seo/draft/openai_key' => 'fixture-key',
            'kramkit_seo/draft/variants' => '2',
            'kramkit_seo/draft/attempts' => '1',
            'kramkit_seo/draft/retention' => '365',
            'general/locale/code' => 'en_US',
        ];

        public function getValue($path, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null)
        {
            return $this->values[$path] ?? null;
        }

        public function isSetFlag($path, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null)
        {
            return (bool) $this->getValue($path, $scopeType, $scopeCode);
        }
    };
    $fake = new class extends Client {
        public array $prompts = [];
        public string $suffix = '';

        public function __construct()
        {
        }

        public function write(string $provider, string $model, string $key, string $prompt, ?float $temperature = null): string
        {
            assertDrafts(
                $provider === 'openai' && $model === 'fixture-model' && $key === 'fixture-key',
                'Unexpected fake provider settings.'
            );
            $this->prompts[] = $prompt;
            $type = str_contains($prompt, 'for this category ') ? 'category' : 'product';
            return json_encode([
                'Fixture draft for ' . $type . ' ' . $this->suffix,
                'Approved draft for ' . $type . ' ' . $this->suffix,
            ], JSON_THROW_ON_ERROR);
        }
    };
    $fake->suffix = bin2hex(random_bytes(6));
    $config = new Config($scope);
    $catalog = $objects->create(Catalog::class, ['config' => $config]);
    $queue = $objects->create(Queue::class, [
        'client' => $fake,
        'catalog' => $catalog,
        'config' => $config,
        'scope' => $scope,
    ]);

    $products = $objects->get(ProductRepositoryInterface::class);
    $categoryFactory = $objects->get(CategoryFactory::class);
    $categoryResource = $objects->get(CategoryResource::class);
    $productValue = static fn (int $store): string => (string) $products->getById(1, false, $store, true)->getMetaTitle();
    $categoryValue = static function (int $store) use ($categoryFactory, $categoryResource): string {
        $category = $categoryFactory->create()->setStoreId($store);
        $categoryResource->load($category, 3);
        return (string) $category->getMetaTitle();
    };
    $resource = $objects->get(ResourceConnection::class);
    $db = $resource->getConnection();
    $table = $resource->getTableName('kramkit_seo_draft');
    $draft = static fn (int $id): array|false => $db->fetchRow(
        $db->select()->from($table)->where('draft_id = ?', $id)
    );
    $snapshot = static fn (): array => [
        'product_default' => $productValue(0),
        'product_store' => $productValue($storeId),
        'category_default' => $categoryValue(0),
        'category_store' => $categoryValue($storeId),
        'rejected_value' => (string) $products->getById(1, false, $storeId, true)->getMetaDescription(),
    ];
    $original = $snapshot();
    $draftIds = [];
    $db->beginTransaction();
    try {
        // Keep the fake worker focused on this run; the surrounding rollback restores scheduling.
        $db->update($table, ['next_at' => '9999-12-31 00:00:00'], ['status = ?' => 'pending']);
        assertDrafts($queue->submit($storeId, 'product', ['1', '01', 1], 'meta_title', 'generate') === 1, 'Equivalent IDs must queue once.');
        $productDraft = (int) $db->lastInsertId($table);
        $draftIds[] = $productDraft;
        assertDrafts($queue->submit($storeId, 'category', [3], 'meta_title', 'improve') === 1, 'Category fixture was not queued.');
        $categoryDraft = (int) $db->lastInsertId($table);
        $draftIds[] = $categoryDraft;
        assertDrafts($queue->submit($storeId, 'product', [1], 'meta_description', 'generate') === 1, 'Rejection fixture was not queued.');
        $rejectedDraft = (int) $db->lastInsertId($table);
        $draftIds[] = $rejectedDraft;

        $queue->execute();
        assertDrafts(count($fake->prompts) === 3, 'Fake provider must receive exactly one call for each draft.');
        foreach ($draftIds as $id) {
            assertDrafts(($draft($id)['status'] ?? null) === 'ready', 'The generated draft is not ready for review.');
        }
        assertDrafts($snapshot() === $original, 'Generating drafts changed the catalog before approval.');

        $queue->review($storeId, $productDraft, 1);
        $queue->review($storeId, $categoryDraft, 1);
        $updated = $snapshot();
        assertDrafts(($draft($productDraft)['status'] ?? null) === 'published', 'Product approval did not publish.');
        assertDrafts(($draft($categoryDraft)['status'] ?? null) === 'published', 'Category approval did not publish.');
        assertDrafts($updated['product_store'] === 'Approved draft for product ' . $fake->suffix, 'Wrong scoped product value.');
        assertDrafts($updated['category_store'] === 'Approved draft for category ' . $fake->suffix, 'Wrong scoped category value.');
        assertDrafts($updated['product_default'] === $original['product_default'], 'Product default scope changed.');
        assertDrafts($updated['category_default'] === $original['category_default'], 'Category default scope changed.');
        assertDrafts((int) $stores->getStore()->getId() === 0, 'Approval did not restore the admin store.');

        foreach (['kramkit_seo/general/enabled', 'kramkit_seo/draft/enabled'] as $gate) {
            $scope->values[$gate] = '0';
            try {
                $queue->review($storeId, $rejectedDraft, 0);
                throw new RuntimeException('A disabled publishing gate accepted a ready draft.');
            } catch (LocalizedException $exception) {
                assertDrafts(str_contains($exception->getMessage(), 'disabled'), 'Expected rejection by the publishing gate.');
            }
            assertDrafts(($draft($rejectedDraft)['status'] ?? null) === 'ready', 'Blocked approval changed the draft status.');
            $scope->values[$gate] = '1';
        }

        $scope->values['kramkit_seo/draft/enabled'] = '0';
        $queue->review($storeId, $rejectedDraft, null);
        assertDrafts(($draft($rejectedDraft)['status'] ?? null) === 'rejected', 'It must remain possible to reject a disabled draft.');
        assertDrafts($snapshot()['rejected_value'] === $original['rejected_value'], 'Rejected text changed the product.');
    } finally {
        $db->rollBack();
    }

    assertDrafts($snapshot() === $original, 'Rollback did not restore the scoped and default catalog values.');
    foreach ($draftIds as $id) {
        assertDrafts($draft($id) === false, 'Rollback left a fixture draft behind.');
    }

    fwrite(STDOUT, "PASS duplicate IDs, approval, rejection, store scope, disable gates and rollback\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
