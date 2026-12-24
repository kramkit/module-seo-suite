<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Landing;

use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Page;
use Magento\Cms\Model\PageFactory;
use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Route\ConfigInterface as Routes;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Throwable;

class Pages
{
    public function __construct(
        private readonly PageFactory $factory,
        private readonly CollectionFactory $collections,
        private readonly PageRepositoryInterface $repository,
        private readonly PageResource $resource,
        private readonly ScopeConfigInterface $config,
        private readonly Routes $routes,
        private readonly UrlFinderInterface $rewrites
    ) {
    }

    /** Include all assignments so a detached or shared generated page is still detected. */
    public function managed(string $prefix): array
    {
        return $this->collections->create()->addFieldToFilter('content', ['like' => $prefix . '%'])->getItems();
    }

    public function matching(array $identifiers, int $storeId): array
    {
        return $this->collections->create()->addStoreFilter($storeId)
            ->addFieldToFilter('identifier', ['in' => $identifiers])->getItems();
    }

    public function onlyAssignedTo(Page $page, int $storeId): bool
    {
        return array_map('intval', $this->resource->lookupStoreIds((int) $page->getId())) === [$storeId];
    }

    public function assertAvailable(string $identifier, int $storeId, ?Page $current): void
    {
        $frontName = explode('/', $identifier, 2)[0];
        if ($this->routes->getRouteByFrontName($frontName, Area::AREA_FRONTEND)) {
            throw new LocalizedException(__('The URL path %1 is already in use.', $identifier));
        }
        foreach (['cms_home_page', 'cms_no_route', 'cms_no_cookies'] as $key) {
            $special = $this->config->getValue('web/default/' . $key, ScopeInterface::SCOPE_STORE, $storeId);
            if ($special === $identifier || ($current !== null && $special === $current->getIdentifier())) {
                throw new LocalizedException(__('The URL of a configured home or fallback page cannot be changed here.'));
            }
        }
        $rewrites = $this->rewrites->findAllByData([
            'store_id' => $storeId,
            'request_path' => [$identifier, $identifier . '/'],
        ]);
        foreach ($rewrites as $rewrite) {
            if (!$current || $rewrite->getEntityType() !== 'cms-page'
                || (int) $rewrite->getEntityId() !== (int) $current->getId()
                || (int) $rewrite->getRedirectType() !== 0
            ) {
                throw new LocalizedException(__('The URL path %1 is already in use.', $identifier));
            }
        }
    }

    public function transaction(array $identifiers, array $ids, callable $work): mixed
    {
        $connection = $this->resource->getConnection();
        $this->resource->beginTransaction();
        try {
            $table = $this->resource->getMainTable();
            $idField = $this->resource->getIdFieldName();
            $connection->fetchCol($connection->select()->from($table, $idField)
                ->where('identifier IN (?)', $identifiers)->forUpdate(true));
            if ($ids !== []) {
                $connection->fetchCol($connection->select()->from($table, $idField)
                    ->where($connection->quoteIdentifier($idField) . ' IN (?)', $ids)->forUpdate(true));
            }
            $result = $work();
            $this->resource->commit();
            return $result;
        } catch (Throwable $error) {
            $this->resource->rollBack();
            throw $error;
        }
    }

    public function save(?Page $current, int $storeId, array $fields): int
    {
        $page = $current === null ? $this->factory->create() : $this->repository->getById($current->getId());
        $page->addData($fields);
        $page->setStoreId($storeId);
        $page->setStores([$storeId]);
        return (int) $this->repository->save($page)->getId();
    }
}
