<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Generator;
use KramKit\SeoSuite\Model\Config;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Psr\Log\LoggerInterface;

class BlogUrls
{
    private const MIRASVIT_MODELS = [
        'Post' => 'getPostUrl',
        'Category' => 'getCategoryUrl',
        'Author' => 'getAuthorUrl',
        'Tag' => 'getTagUrl',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Manager $modules,
        private readonly ObjectManagerInterface $objects,
        private readonly LoggerInterface $logger
    ) {
    }

    /** @return Generator<string> */
    public function get(int $storeId): Generator
    {
        foreach (['mirasvit' => 'Mirasvit_Blog', 'mageplaza' => 'Mageplaza_Blog', 'aheadworks' => 'Aheadworks_Blog'] as $source => $module) {
            if (!$this->config->flag('sitemap/xml_blog_' . $source, $storeId) || !$this->modules->isEnabled($module)) {
                continue;
            }
            try {
                yield from match ($source) {
                    'mirasvit' => $this->mirasvit($storeId),
                    'mageplaza' => $this->mageplaza($storeId),
                    'aheadworks' => $this->aheadworks($storeId),
                };
            } catch (\Throwable $error) {
                $this->logger->warning('A sitemap blog provider could not supply all URLs.', [
                    'module' => $module, 'store_id' => $storeId, 'exception' => $error,
                ]);
            }
        }
    }

    private function mirasvit(int $storeId): Generator
    {
        $url = $this->objects->get('Mirasvit\\Blog\\Model\\Url');
        yield (string) $url->getBaseUrl();
        foreach (self::MIRASVIT_MODELS as $kind => $method) {
            $repository = $this->objects->get('Mirasvit\\Blog\\Api\\Repository\\' . $kind . 'RepositoryInterface');
            $collection = $repository->getCollection();
            if (is_callable([$collection, 'setStoreId'])) {
                $collection->setStoreId($storeId);
            }
            if (is_callable([$collection, 'addStoreFilter'])) {
                $collection->addStoreFilter($storeId);
            }
            if ($kind === 'Category') {
                $collection->excludeRoot();
            }
            if ($kind === 'Post' || $kind === 'Category') {
                $collection->addVisibilityFilter();
                $collection->addAttributeToSelect('url_key');
            }
            foreach ($collection as $item) {
                if (!$this->isNoindex($item)) {
                    yield (string) $url->{$method}($item, $kind === 'Post' ? false : ['_nosid' => true]);
                }
            }
        }
    }

    private function mageplaza(int $storeId): Generator
    {
        $helper = $this->objects->get('Mageplaza\\Blog\\Helper\\Data');
        if (is_callable([$helper, 'isEnabled']) && !$helper->isEnabled($storeId)) {
            return;
        }

        $prefix = trim((string) $helper->getRoute($storeId), '/');
        $suffix = (string) $helper->getUrlSuffix($storeId);
        if ($prefix === '') {
            return;
        }
        yield $prefix . $suffix;
        foreach (['TYPE_POST', 'TYPE_CATEGORY', 'TYPE_TAG', 'TYPE_TOPIC'] as $name) {
            $type = constant(get_class($helper) . '::' . $name);
            $items = $name === 'TYPE_POST' ? $helper->getPostList($storeId) : $helper->getObjectList($type, $storeId);
            foreach ($items as $item) {
                $key = trim((string) $item->getUrlKey(), '/');
                if ($key !== '' && !$this->isNoindex($item)) {
                    yield $prefix . '/' . $type . '/' . $key . $suffix;
                }
            }
        }
    }

    private function aheadworks(int $storeId): Generator
    {
        $provider = $this->objects->get('Aheadworks\\Blog\\Model\\Sitemap\\ItemsProviderComposite');
        $method = is_callable([$provider, 'getItems23x']) ? 'getItems23x' : 'getItems';
        foreach ($provider->{$method}($storeId) as $group) {
            $collection = is_callable([$group, 'getCollection']) ? $group->getCollection() : null;
            foreach (is_iterable($collection) ? $collection : [$group] as $item) {
                if (is_object($item) && is_callable([$item, 'getUrl']) && !$this->isNoindex($item)) {
                    yield (string) $item->getUrl();
                }
            }
        }
    }

    private function isNoindex(object $item): bool
    {
        return is_callable([$item, 'getData']) && stripos((string) $item->getData('meta_robots'), 'noindex') !== false;
    }
}
