<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use KramKit\SeoSuite\Model\Config;
use Magento\Catalog\Model\Category\Image;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\DataObject;
use Magento\Framework\UrlInterface;
use Magento\Sitemap\Model\ResourceModel\Catalog\Category;
use Magento\Store\Model\StoreManagerInterface;

class CategoryImages
{
    public function __construct(
        private readonly Config $config,
        private readonly CollectionFactory $categories,
        private readonly Image $image,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function afterGetCollection(Category $subject, array|false $items, $storeId): array|false
    {
        $storeId = (int) $storeId;
        if (
            !$items || !$this->config->enabled($storeId) || !$this->config->flag('sitemap/xml', $storeId)
            || !$this->config->flag('sitemap/xml_category_images', $storeId)
        ) {
            return $items;
        }

        $store = $this->stores->getStore($storeId);
        $categories = $this->categories->create()
            ->setStoreId($storeId)
            ->addAttributeToSelect(['name', 'image'])
            ->addIdFilter(array_keys($items));
        foreach ($categories as $category) {
            $url = $this->image->getUrl($category);
            if ($url === '') {
                continue;
            }
            if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
                $base = parse_url((string) $store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA));
                if (!isset($base['scheme'], $base['host'])) {
                    continue;
                }
                $authority = $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
                $url = $base['scheme'] . '://' . $authority . $url;
            }
            if (!preg_match('~^https?://~i', $url)) {
                continue;
            }
            $items[$category->getId()]->setImages(new DataObject([
                'title' => $category->getName(),
                'thumbnail' => $url,
                'collection' => [new DataObject(['url' => $url])],
            ]));
        }

        return $items;
    }
}
