<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use KramKit\SeoSuite\Model\Url\Address;
use KramKit\SeoSuite\Model\Url\CmsHierarchy;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Cms\Api\GetUtilityPageIdentifiersInterface;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as PageCollectionFactory;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\UrlInterface;

class Listing
{
    private const PAGE_SIZE = 50;

    public function __construct(
        private readonly CategoryCollectionFactory $categories,
        private readonly ProductCollectionFactory $products,
        private readonly PageCollectionFactory $pages,
        private readonly GetUtilityPageIdentifiersInterface $utilityPages,
        private readonly Visibility $visibility,
        private readonly UrlInterface $url,
        private readonly HtmlOptions $options,
        private readonly Address $address,
        private readonly CmsHierarchy $cmsHierarchy
    ) {
    }

    public function getPage(Section $section, int $number, int $storeId, int $rootCategoryId): ?ListingPage
    {
        $collection = match ($section) {
            Section::Categories => $this->categoryCollection($storeId, $rootCategoryId),
            Section::Products => $this->productCollection($storeId),
            Section::Pages => $this->pageCollection($storeId),
        };
        $this->applyHtmlOptions($collection, $section, $storeId);
        $collection->setPageSize(self::PAGE_SIZE);
        $lastPage = (int) $collection->getLastPageNumber();
        if ($number < 1 || $number > $lastPage) {
            return null;
        }

        $links = [];
        $collection->setCurPage($number);
        $items = $collection->getItems();
        if ($section === Section::Pages) {
            $this->cmsHierarchy->preload(array_keys($items), $storeId);
        }
        foreach ($items as $item) {
            $link = match ($section) {
                Section::Categories => [
                    'title' => (string) $item->getName(),
                    'url' => (string) $item->getUrl(),
                ],
                Section::Products => [
                    'title' => (string) $item->getName(),
                    'url' => (string) $item->getUrlModel()->getUrl($item, ['_ignore_category' => true, '_nosid' => true]),
                ],
                Section::Pages => [
                    'title' => (string) $item->getTitle(),
                    'url' => $this->url->getUrl('', [
                        '_direct' => $this->cmsHierarchy->path((int) $item->getId(), (string) $item->getIdentifier(), $storeId),
                        '_scope' => $storeId,
                        '_nosid' => true,
                        '_query' => [],
                    ]),
                ],
            };
            $link['url'] = $this->address->format($link['url'], $storeId);
            $links[] = $link;
        }
        return new ListingPage($section, $number, $lastPage, $links);
    }

    private function applyHtmlOptions(AbstractDb $collection, Section $section, int $storeId): void
    {
        EntityExclusions::apply($collection, 'html');
        $excluded = $this->options->excluded($section, $storeId);
        $byName = $this->options->sortedByName($storeId);
        if ($section === Section::Pages) {
            if ($excluded !== []) {
                $collection->addFieldToFilter('page_id', ['nin' => $excluded]);
            }
            if ($byName) {
                $collection->setOrder('title', 'ASC');
            }
            $collection->addOrder('page_id', 'ASC');
            return;
        }

        if ($excluded !== []) {
            $collection->addFieldToFilter('entity_id', ['nin' => $excluded]);
        }
        if ($section === Section::Categories && ($depth = $this->options->depth($storeId)) > 0) {
            $collection->addLevelFilter(1 + $depth);
        }
        if ($byName) {
            $collection->addAttributeToSort('name', 'ASC');
        }
        $collection->addAttributeToSort('entity_id', 'ASC');
    }

    public function categoryCollection(int $storeId, int $rootCategoryId): AbstractDb
    {
        return $this->categories->create()
            ->setStoreId($storeId)
            ->addAttributeToSelect('name')
            ->addPathsFilter(Category::TREE_ROOT_ID . '/' . $rootCategoryId . '/')
            ->addIsActiveFilter()
            ->addUrlRewriteToResult();
    }

    public function productCollection(int $storeId): AbstractDb
    {
        return $this->products->create()
            ->setStoreId($storeId)
            ->addStoreFilter($storeId)
            ->addAttributeToSelect(['name', 'url_key'])
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', ['in' => $this->visibility->getVisibleInSiteIds()]);
    }

    public function pageCollection(int $storeId): AbstractDb
    {
        $collection = $this->pages->create()
            ->addStoreFilter($storeId)
            ->addFieldToFilter('is_active', 1);
        $utilityPages = [];
        foreach ($this->utilityPages->execute() as $identifier) {
            if ($identifier !== null && $identifier !== '') {
                $utilityPages[] = explode('|', $identifier, 2)[0];
            }
        }
        if ($utilityPages !== []) {
            $collection->addFieldToFilter('identifier', ['nin' => $utilityPages]);
        }
        return $collection;
    }
}
