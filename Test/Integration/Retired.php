<?php

declare(strict_types=1);

// Run from a local Magento installation with its root, store code, and active category ID.

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Link\DeletedRedirects;
use KramKit\SeoSuite\Model\Link\EntityPaths;
use KramKit\SeoSuite\Model\Link\RetiredPaths;
use KramKit\SeoSuite\Model\Link\RuleParser;
use KramKit\SeoSuite\Model\Link\StorePath;
use KramKit\SeoSuite\Observer\Link\DeletedRedirect;
use KramKit\SeoSuite\Plugin\Link\CaptureDeleted;
use Magento\Catalog\Model\ProductFactory;
use Magento\CatalogUrlRewrite\Observer\ProductProcessUrlRewriteRemovingObserver;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\State;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewriteFactory;
use Psr\Log\LoggerInterface;

if (PHP_SAPI !== 'cli' || $argc !== 4 || !ctype_digit($argv[3])) {
    fwrite(STDERR, "Usage: php Test/Integration/Retired.php MAGENTO_ROOT STORE_CODE CATEGORY_ID\n");
    exit(2);
}

function expectRetired(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    $root = realpath($argv[1]);
    expectRetired($root !== false && is_file($root . '/app/bootstrap.php'), 'A local Magento root is required.');
    $deployment = require $root . '/app/etc/env.php';
    expectRetired(strtolower((string) ($deployment['MAGE_MODE'] ?? '')) !== 'production', 'Use a local nonproduction deployment.');
    expectRetired(!empty($deployment['db']['connection']), 'No local database connection is configured.');
    foreach ($deployment['db']['connection'] as $connection) {
        $host = parse_url('tcp://' . (string) ($connection['host'] ?? ''), PHP_URL_HOST);
        expectRetired(in_array($host, ['localhost', '127.0.0.1', '[::1]'], true), 'Refusing a nonlocal database.');
    }
    unset($deployment);

    require $root . '/app/bootstrap.php';
    $objects = Bootstrap::create(BP, $_SERVER)->getObjectManager();
    $objects->get(State::class)->setAreaCode(Area::AREA_FRONTEND);
    $stores = $objects->get(StoreManagerInterface::class);
    $store = $stores->getStore($argv[2]);
    $storeId = (int) $store->getId();
    expectRetired($storeId > 0 && (bool) $store->getIsActive() && $store->getCode() === $argv[2], 'Select an active storefront by code.');
    $stores->setCurrentStore($storeId);

    $categoryId = (int) $argv[3];
    $entities = $objects->get(EntityPaths::class);
    $paths = $objects->get(StorePath::class);
    $category = $entities->resolve('category:' . $categoryId, $storeId);
    expectRetired($category !== null, 'Select an active category in the store root tree.');
    $expected = $paths->href($store->getBaseUrl(), $category['path']);
    expectRetired($expected !== null, 'Unable to form the category path.');

    $requestPath = 'retired-check-' . bin2hex(random_bytes(12)) . '.html';
    $product = $objects->get(ProductFactory::class)->create();
    $product->setId(2147483647)->setData('category_ids', []);
    $fixture = $objects->get(UrlRewriteFactory::class)->create()
        ->setEntityId((int) $product->getId())->setEntityType('product')
        ->setRequestPath($requestPath)->setTargetPath('catalog/product/view/id/' . $product->getId())
        ->setStoreId($storeId)->setRedirectType(0)->setMetadata(['category_id' => $categoryId]);

    $nativeFinder = $objects->get(UrlFinderInterface::class);
    $finder = new class ($nativeFinder, $fixture) implements UrlFinderInterface {
        public function __construct(private UrlFinderInterface $nativeFinder, private object $fixture)
        {
        }

        public function findOneByData(array $data)
        {
            return $this->nativeFinder->findOneByData($data);
        }

        public function findAllByData(array $data)
        {
            expectRetired(
                $data['entity_type'] === 'product' && $data['entity_id'] === $this->fixture->getEntityId()
                    && $data['redirect_type'] === 0 && $data['store_id'] === [$this->fixture->getStoreId()],
                'Capture did not request the fixture product rewrite for the selected store.'
            );
            return [$this->fixture];
        }
    };

    $scope = new class ($storeId) implements ScopeConfigInterface {
        public function __construct(private int $storeId)
        {
        }

        public function getValue($path, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null)
        {
            if ((int) $scopeCode !== $this->storeId) {
                return null;
            }
            return match ($path) {
                'kramkit_seo/general/enabled', 'kramkit_seo/links/deleted_enabled' => '1',
                'kramkit_seo/links/deleted_status' => '302',
                'kramkit_seo/links/deleted_retention' => '30',
                'kramkit_seo/links/deleted_mode' => 'product',
                default => '',
            };
        }

        public function isSetFlag($path, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null)
        {
            return (bool) $this->getValue($path, $scopeType, $scopeCode);
        }
    };

    $resources = $objects->get(ResourceConnection::class);
    $table = $resources->getTableName('kramkit_seo_deleted_redirect');
    $database = $resources->getConnection();
    expectRetired($database->getTransactionLevel() === 0, 'A clean database connection is required.');
    $reader = $database->select()->from($table)
        ->where('store_id = ?', $storeId)->where('request_path = ?', $requestPath);
    expectRetired($database->fetchRow($reader) === false, 'The generated fixture path is already stored.');

    $service = new DeletedRedirects(new Config($scope), $resources, $stores, $finder, $paths, $entities, new RuleParser($paths));
    $management = new RetiredPaths($resources, $stores, $paths, $service);
    $capture = $objects->create(CaptureDeleted::class, ['redirects' => $service]);
    $response = $objects->create(HttpResponse::class);
    $flags = $objects->create(ActionFlag::class);
    $observer = new DeletedRedirect($service, $stores, $response, $flags, $objects->get(LoggerInterface::class));
    $request = new class ('/' . $requestPath) extends Http {
        public function __construct(private string $path)
        {
        }

        public function getOriginalPathInfo(): string
        {
            return $this->path;
        }

        public function getRequestUri(): string
        {
            return $this->path;
        }

        public function getMethod(): string
        {
            return 'HEAD';
        }

        public function isAjax(): bool
        {
            return false;
        }
    };

    $database->beginTransaction();
    try {
        $capture->beforeExecute(
            $objects->get(ProductProcessUrlRewriteRemovingObserver::class),
            new Observer(['event' => new Event(['product' => $product])])
        );
        $record = $database->fetchRow($reader);
        expectRetired(is_array($record) && (int) $record['category_id'] === $categoryId, 'The retired path was not captured.');
        expectRetired(strtotime($record['expires_at'] . ' UTC') > time(), 'The recorded expiry is invalid.');

        $observer->execute(new Observer(['event' => new Event(['request' => $request])]));
        expectRetired($response->getHttpResponseCode() === 302, 'The 404 observer did not set the configured status.');
        $location = $response->getHeader('Location');
        expectRetired($location !== false && $location->getFieldValue() === $expected, 'The 404 response did not target the store category.');
        expectRetired($response->getBody() === '', 'The HEAD redirect has a body.');
        expectRetired((bool) $flags->get('', ActionInterface::FLAG_NO_DISPATCH), 'The native 404 action was not suppressed.');
        $latest = $management->record($storeId, $requestPath);
        expectRetired((int) $latest['hit_count'] === 1 && $latest['last_hit_at'] !== null, 'The redirect response was not counted.');
        expectRetired(
            $management->browse($storeId, 'enabled', $requestPath, 2)['total'] === 1,
            'The filtered retired URL is missing.'
        );

        $management->change($latest, $latest['revision'], false, $categoryId);
        expectRetired(
            $service->destination('/' . $requestPath, $storeId, $store->getBaseUrl()) === null,
            'A switched-off path still redirects.'
        );
        expectRetired(
            $management->browse($storeId, 'disabled', $requestPath, 1)['total'] === 1,
            'The disabled retired URL is missing.'
        );
        $staleDeleteRejected = false;
        try {
            $management->remove($latest, $latest['revision']);
        } catch (LocalizedException) {
            $staleDeleteRejected = true;
        }
        expectRetired($staleDeleteRejected, 'An outdated editor removed a newer record.');

        $latest = $management->record($storeId, $requestPath);
        expectRetired((int) $latest['override_category_id'] === $categoryId, 'The destination override was not saved.');
        $management->change($latest, $latest['revision'], true, $categoryId);
        $target = $service->destination('/' . $requestPath, $storeId, $store->getBaseUrl());
        expectRetired($target !== null && $target['url'] === $expected, 'The active override did not resolve.');

        $database->update($table, ['expires_at' => gmdate('Y-m-d H:i:s', time() - 60)], [
            'store_id = ?' => $storeId,
            'request_path = ?' => $requestPath,
        ]);
        expectRetired($service->destination('/' . $requestPath, $storeId, $store->getBaseUrl()) === null, 'An expired path still resolves.');
        $latest = $management->record($storeId, $requestPath);
        $management->remove($latest, $latest['revision']);
        expectRetired($management->browse($storeId, 'expired', $requestPath, 1)['total'] === 0, 'Removal left an archived row.');
    } finally {
        $database->rollBack();
    }

    expectRetired($database->getTransactionLevel() === 0 && $database->fetchRow($reader) === false, 'The fixture rollback was not clean.');
    fwrite(STDOUT, "Verified capture, HEAD response and count, filters, editing, stale edit protection, expiry, removal, and rollback.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
