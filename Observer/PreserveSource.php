<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Observer;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Link\RuleParser;
use KramKit\SeoSuite\Model\Link\StorePath;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Cms\Model\Page;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;

/** Only retain paths tied to existing manual rules, inside the entity delete transaction. */
final class PreserveSource implements ObserverInterface
{
    public const TABLE = 'kramkit_seo_redirect_source';

    public function __construct(
        private readonly Config $config,
        private readonly ResourceConnection $resources,
        private readonly StoreManagerInterface $stores,
        private readonly UrlFinderInterface $rewrites,
        private readonly StorePath $paths,
        private readonly RuleParser $parser
    ) {
    }

    public function execute(Observer $observer): void
    {
        $entity = $observer->getEvent()->getObject();
        if (!$entity instanceof Category && !$entity instanceof Product && !$entity instanceof Page) {
            return;
        }
        $db = $this->resources->getConnection();
        if (!$entity->getId() || !$db->getTransactionLevel()) {
            return;
        }
        [$type, $selector] = match (true) {
            $entity instanceof Product => ['product', 'product:' . $entity->getSku()],
            $entity instanceof Category => ['category', 'category:' . $entity->getId()],
            $entity instanceof Page => ['cms-page', 'cms:' . $entity->getIdentifier()],
            default => [null, null]
        };
        if (!$type) {
            return;
        }
        foreach ($this->stores->getStores() as $store) {
            $id = (int) $store->getId();
            if (!$this->config->enabled($id) || !$this->config->flag('links/keep_sources', $id)) {
                continue;
            }
            $rules = $this->parser->parseAdvancedRedirects($this->config->value('links/advanced_redirects', $id));
            if (!in_array($selector, array_column($rules, 'source'), true)) {
                continue;
            }
            $rows = [];
            foreach ($this->rewrites->findAllByData([
                'entity_type' => $type, 'entity_id' => (int) $entity->getId(), 'redirect_type' => 0, 'store_id' => $id
            ]) as $rewrite) {
                $path = (string) $rewrite->getRequestPath();
                if ($path !== '' && strlen($path) <= 255 && $this->paths->isPublic('/' . $path)) {
                    $rows[] = ['store_id' => $id, 'request_path' => $path, 'selector' => $selector];
                }
            }
            if ($rows) {
                $db->insertOnDuplicate($this->resources->getTableName(self::TABLE), $rows, ['selector']);
            }
        }
    }

    public function selector(string $path, int $id): ?string
    {
        if (!$this->config->flag('links/keep_sources', $id)) {
            return null;
        }
        $db = $this->resources->getConnection();
        $query = $db->select()->from($this->resources->getTableName(self::TABLE), ['selector'])
            ->where('store_id = ?', $id)->where('BINARY request_path = ?', substr($path, 1));
        return $db->fetchOne($query) ?: null;
    }
}
