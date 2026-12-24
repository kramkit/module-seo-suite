<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\CatalogUrlRewrite\Model\CategoryUrlPathGenerator;
use Magento\CatalogUrlRewrite\Model\ProductUrlPathGenerator;
use Magento\Cms\Model\Page;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;

class Paths
{
    public function __construct(
        private readonly CategoryUrlPathGenerator $categories,
        private readonly ProductUrlPathGenerator $products,
        private readonly UrlFinderInterface $rewrites,
        private readonly ScopeConfigInterface $config
    ) {
    }

    public function cmsType(Page $page, int $storeId): string
    {
        return $page->getIdentifier() === $this->config->getValue(
            'web/default/cms_home_page',
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ? 'home' : 'cms';
    }

    public function assertAvailable(Product|Category|Page $entity, string $key, int $storeId): string
    {
        if ($key === '') {
            throw new LocalizedException(__('An empty URL key cannot be written by a template.'));
        }
        if ($entity instanceof Page) {
            if (
                $this->cmsType($entity, $storeId) === 'home' || $entity->getIdentifier() === $this->config->getValue(
                    'web/default/cms_no_route',
                    ScopeInterface::SCOPE_STORE,
                    $storeId
                )
            ) {
                throw new LocalizedException(__('The URL of a configured home or fallback page cannot be changed here.'));
            }
            $path = $key;
            $type = 'cms-page';
        } else {
            $candidate = clone $entity;
            $candidate->setUrlKey($key);
            $candidate->unsetData('url_path');
            if ($candidate instanceof Product) {
                $path = $this->products->getUrlPathWithSuffix($candidate, $storeId);
                $type = 'product';
            } else {
                $path = $this->categories->getUrlPathWithSuffix($candidate, $storeId);
                $type = 'category';
            }
        }

        $rewrite = $this->rewrites->findOneByData(['request_path' => $path, 'store_id' => $storeId]);
        if ($rewrite && ($rewrite->getEntityType() !== $type || (int) $rewrite->getEntityId() !== (int) $entity->getId())) {
            throw new LocalizedException(__('The URL path %1 is already in use.', $path));
        }

        return $path;
    }
}
