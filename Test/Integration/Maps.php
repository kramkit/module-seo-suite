<?php

declare(strict_types=1);

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Sitemap\Listing;
use KramKit\SeoSuite\Model\Sitemap\Paths;
use KramKit\SeoSuite\Model\Sitemap\Section;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem;
use Magento\Framework\UrlInterface;
use Magento\Sitemap\Model\Batch\Sitemap as BatchSitemap;
use Magento\Sitemap\Model\Sitemap;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    fwrite(STDERR, "Usage: php Test/Integration/Maps.php <local Magento root> <store code>\n");
    exit(2);
}

function assertMaps(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function localMapsHost(string $host): bool
{
    $host = strtolower(trim($host, '[]'));
    if (in_array($host, ['localhost', '::1', '127.0.0.1'], true)) {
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

function readMaps(string $folder, string $filename): array
{
    $root = simplexml_load_file($folder . '/' . $filename, SimpleXMLElement::class, LIBXML_NONET);
    assertMaps($root !== false, 'Native generator did not produce valid XML.');
    if ($root->getName() === 'sitemapindex') {
        $urls = [];
        foreach ($root->sitemap as $part) {
            $partName = basename((string) parse_url((string) $part->loc, PHP_URL_PATH));
            assertMaps($partName !== $filename && preg_match('/^[a-z0-9_-]+\.xml$/', $partName) === 1, 'Invalid part name.');
            array_push($urls, ...readMaps($folder, $partName));
        }
        return $urls;
    }
    assertMaps($root->getName() === 'urlset', 'Native generator returned an unexpected XML format.');
    $urls = [];
    foreach ($root->url as $entry) {
        $urls[] = (string) $entry->loc;
    }
    return $urls;
}

function deleteMapsTemp(string $directory): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($directory);
}

$temp = null;
try {
    $root = realpath($argv[1]);
    assertMaps($root !== false && is_file($root . '/app/bootstrap.php'), 'A local Magento root is required.');
    $deployment = require $root . '/app/etc/env.php';
    assertMaps(!isset($deployment['resource']['default_setup']['connection'])
        || $deployment['resource']['default_setup']['connection'] === 'default', 'Expected local default connection.');
    foreach ($deployment['db']['connection'] ?? [] as $connection) {
        $address = (string) ($connection['host'] ?? '');
        $host = parse_url('tcp://' . $address, PHP_URL_HOST);
        assertMaps(is_string($host) && localMapsHost($host), 'Refusing to connect to a non-local database.');
    }
    assertMaps(strtolower($deployment['MAGE_MODE'] ?? '') !== 'production', 'Refusing production-mode Magento.');
    unset($deployment);

    require $root . '/app/bootstrap.php';
    $objects = Bootstrap::create(BP, $_SERVER)->getObjectManager();
    $objects->get(State::class)->setAreaCode(Area::AREA_FRONTEND);
    $storeManager = $objects->get(StoreManagerInterface::class);
    $store = $storeManager->getStore($argv[2]);
    $storeId = (int) $store->getId();
    assertMaps($storeId > 0 && $store->isActive(), 'An active storefront store view is required.');
    $storeManager->setCurrentStore($storeId);
    $base = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK, $store->isFrontUrlSecure());
    $host = parse_url($base, PHP_URL_HOST);
    assertMaps(is_string($host) && localMapsHost($host), 'Refusing to test a non-local storefront base URL.');

    $listing = $objects->get(Listing::class);
    foreach (Section::cases() as $section) {
        $page = $listing->getPage($section, 1, $storeId, (int) $store->getRootCategoryId());
        assertMaps($page !== null && count($page->links) <= 50, 'First HTML section page is invalid.');
        assertMaps(
            $listing->getPage($section, $page->lastPage + 1, $storeId, (int) $store->getRootCategoryId()) === null,
            'HTML section accepts an out-of-range page.'
        );
    }

    $config = $objects->get(Config::class);
    assertMaps($config->enabled($storeId) && $config->flag('sitemap/xml', $storeId), 'Select a store with XML rules enabled.');
    $excluded = Paths::parse($config->value('sitemap/exclude', $storeId));
    $additional = array_diff_key(Paths::parse($config->value('sitemap/extra', $storeId)), $excluded);
    $temp = sys_get_temp_dir() . '/maps-' . bin2hex(random_bytes(12));
    assertMaps(mkdir($temp, 0700), 'Could not create a private temporary directory.');
    $directoryList = new DirectoryList($root, [
        DirectoryList::PUB => [DirectoryList::PATH => $temp . '/public'],
        DirectoryList::MEDIA => [DirectoryList::PATH => $temp . '/media'],
        DirectoryList::SYS_TMP => [DirectoryList::PATH => $temp . '/staging'],
    ]);
    $filesystem = $objects->create(Filesystem::class, ['directoryList' => $directoryList]);
    $filesystem->getDirectoryWrite(DirectoryList::PUB)->create('maps');
    $filesystem->getDirectoryWrite(DirectoryList::SYS_TMP)->create('maps');
    $connection = $objects->get(ResourceConnection::class)->getConnection();
    $emulation = $objects->get(Emulation::class);

    foreach (['standard' => Sitemap::class, 'batch' => BatchSitemap::class] as $type => $modelClass) {
        $name = $type . '.xml';
        $connection->beginTransaction();
        $emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
        try {
            $model = $objects->create($modelClass, ['filesystem' => $filesystem, 'resource' => $objects->get(
                Magento\Sitemap\Model\ResourceModel\Sitemap::class
            )]);
            $model->setStoreId($storeId)->setSitemapPath('maps/')->setSitemapFilename($name);
            $model->generateXml();
            assertMaps((int) $model->getId() > 0, 'Native sitemap save did not use the test transaction.');
            $urls = readMaps($temp . '/public/maps', $name);
            assertMaps($urls !== [] && count($urls) === count(array_unique($urls)), 'Duplicate or missing URLs in ' . $type);
            foreach ($additional as $path) {
                assertMaps(in_array(rtrim($base, '/') . '/' . $path, $urls, true), 'Extra path missing in ' . $type);
            }
            foreach ($excluded as $path) {
                assertMaps(!in_array(rtrim($base, '/') . '/' . $path, $urls, true), 'Excluded URL present in ' . $type);
            }
            fwrite(STDOUT, sprintf("%s sitemap verified (%d URLs).\n", $type, count($urls)));
        } finally {
            $emulation->stopEnvironmentEmulation();
            $connection->rollBack();
        }
    }
    fwrite(STDOUT, "HTML collections verified for all three sections.\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    $code = 1;
} finally {
    if ($temp !== null && is_dir($temp)) {
        deleteMapsTemp($temp);
    }
}
exit($code ?? 0);
