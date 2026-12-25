<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\EntityData;
use KramKit\SeoSuite\Model\Page\Indexing;
use KramKit\SeoSuite\Model\Page\Markup;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Cms\Model\Page as CmsPage;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Result\Page as Result;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

final class Page
{
    private const TYPES = [
        'catalog_category_view' => 'category', 'catalog_product_view' => 'product',
        'cms_index_index' => 'home', 'cms_page_view' => 'cms', 'catalogsearch_result_index' => 'search'
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Http $request,
        private readonly Registry $registry,
        private readonly Resolver $layer,
        private readonly CmsPage $cms,
        private readonly StoreManagerInterface $stores,
        private readonly EntityData $entities,
        private readonly Composer $composer,
        private readonly Indexing $indexing,
        private readonly Markup $markup,
        private readonly LoggerInterface $logger,
        private readonly Title $title,
        private readonly \KramKit\SeoSuite\Model\Url\CmsHierarchy $hierarchy,
        private readonly \KramKit\SeoSuite\Model\Faq\Questions $questions,
        private readonly \KramKit\SeoSuite\Model\Llms\Discovery $discovery
    ) {
    }

    /** Product controllers finalize page metadata after layout_generate_blocks_after. */
    public function beforeRenderResult(Result $subject): void
    {
        $type = self::TYPES[$this->request->getFullActionName()] ?? null;
        if (!$this->config->enabled()) {
            return;
        }
        try {
            if (in_array($this->request->getFullActionName(), preg_split(
                '/[\s,]+/', trim($this->config->value('general/exact_actions')), -1, PREG_SPLIT_NO_EMPTY
            ), true)) {
                $title = $subject->getConfig()->getTitle();
                $this->title->replace($title, (string) $title->getShortHeading());
            }
            if (!$type && $this->landing()) {
                $type = $this->composer->pathType(
                    $this->request->getOriginalPathInfo(),
                    (int) $this->stores->getStore()->getId()
                );
            }
            if ($type) {
                $this->prepare($subject, $type);
            } elseif ($directive = $this->indexing->actionDirective($this->request->getFullActionName())) {
                $subject->getConfig()->setRobots($directive);
            }
        } catch (LocalizedException $error) {
            $this->logger->warning('KramKit SEO Suite: ' . $error->getMessage());
        }
    }

    private function landing(): bool
    {
        if (
            !in_array($this->request->getMethod(), ['GET', 'HEAD'], true)
            || $this->request->isXmlHttpRequest()
            || in_array($this->request->getActionName(), ['noRoute', 'noroute', 'denied'], true)
            || in_array($this->request->getModuleName(), ['checkout', 'customer', 'sales', 'wishlist'], true)
        ) {
            return false;
        }
        return true;
    }

    private function prepare(Result $result, string $type): void
    {
        $head = $result->getConfig();
        $head->publicBuild();
        $layout = $result->getLayout();
        $store = $this->stores->getStore();
        $base = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK);
        $filters = $labels = [];
        $page = $last = 1;
        if ($type === 'category') {
            $active = $this->layer->get()->getState()->getFilters();
            if ($active && !$this->config->flag('indexing/filters')) {
                return;
            }
            foreach ($active as $item) {
                $code = (string) $item->getFilter()->getRequestVar();
                $filters[$code][] = (string) $item->getValueString();
                $labels[] = (string) $item->getLabel();
            }
            if ($filters) {
                $type = 'filtered';
                foreach ($filters as $code => $values) {
                    $filters[$code] = implode(',', array_unique($values));
                }
            }
            $raw = $this->request->getParam('p');
            $page = is_scalar($raw) ? max(1, (int) $raw) : 1;
            if ($this->config->flag('indexing/adjacent')) {
                $list = $layout->getBlock('category.products.list');
                $toolbar = $layout->getBlock('product_list_toolbar');
                if ($list && $toolbar) {
                    // Fulltext collections freeze the returned IDs on the first count.
                    // Count on a clone so the theme can still set the actual page, sort and limit.
                    $collection = clone $list->getLoadedProductCollection();
                    $limit = (int) $toolbar->getLimit();
                    if ($limit > 0) {
                        $collection->setPageSize(1)->setCurPage(1);
                        $last = (int) ceil($collection->getSize() / $limit);
                    }
                }
            }
        }
        if (in_array($type, ['landing', 'brand'], true)) {
            $path = $this->request->getOriginalPathInfo();
            $url = rtrim($base, '/') . $path;
            $raw = $this->request->getParam('p');
            $page = is_scalar($raw) ? max(1, (int) $raw) : 1;
            $entity = new \Magento\Framework\DataObject();
            $context = ['type' => $type, 'id' => 0, 'path' => $path, 'filters' => []];
            $original = [
                'title' => $head->getTitle()->getShortHeading(), 'description' => $head->getDescription(),
                'keywords' => $head->getKeywords(), 'h1' => ($layout->getBlock('page.main.title') ?: null)?->getPageTitle()
            ];
            $data = [
                'name' => $original['title'], 'page' => $page > 1 ? $page : '', 'store' => $store->getName(), 'website' => $store->getWebsite()->getName(),
                'meta_title' => $original['title'], 'meta_description' => $original['description'],
                'meta_keywords' => $original['keywords']
            ];
        } elseif ($type === 'search') {
            $context = ['type' => $type, 'id' => 0, 'path' => '/catalogsearch/result/', 'filters' => []];
            $data = $original = [];
            $url = $base . 'catalogsearch/result/';
            $entity = null;
        } else {
            $entity = match ($type) {
                'product' => $this->registry->registry('current_product'),
                'category', 'filtered' => $this->registry->registry('current_category'),
                default => $this->cms
            };
            if (!$entity || !$entity->getId()) {
                return;
            }
            $url = match ($type) {
                'product' => $entity->getUrlModel()->getUrl(
                    $entity,
                    ['_ignore_category' => true, '_nosid' => true]
                ),
                'category', 'filtered' => $entity->getUrl(),
                'home' => $base,
                default => $base . $this->hierarchy->path((int) $entity->getId(), (string) $entity->getIdentifier(), (int) $store->getId())
            };
            $url = (string) preg_replace('~[?#].*$~', '', (string) $url);
            $path = str_starts_with($url, $base) ? '/' . substr($url, strlen($base)) : parse_url($url, PHP_URL_PATH);
            [$context, $data, $original] = $this->entities->build($entity, $store, $type, (string) $path);
            $context['identifier'] = $entity->getData('identifier');
            $context['filters'] = $filters;
            $data['filters'] = implode(', ', $labels);
            $data['page'] = $page > 1 ? $page : '';
        }
        $context += ['url' => $url, 'base' => $base, 'page' => $page, 'last' => $last];
        $output = $this->composer->resolve($context, $data, $original, (int) $store->getId());
        if ($entity && $type !== 'filtered') {
            $custom = (string) $entity->getData('kramkit_seo_canonical');
            $directive = $entity->getData('kramkit_seo_robots');
            if (\KramKit\SeoSuite\Model\Page\Rules::validUrl($custom, true, true)) {
                $output['canonical'] = $custom;
            }
            if (in_array($directive, \KramKit\SeoSuite\Model\Source\Robots::VALUES, true)) {
                $output['robots'] = $directive;
            }
            if ($entity->getData('kramkit_seo_heading')) {
                $output['h1'] = \KramKit\SeoSuite\Model\Page\Text::clean((string) $entity->getData('kramkit_seo_heading'));
            }
        }
        if (in_array($type, ['landing', 'brand'], true) && !isset($output['robots'])) {
            $directive = $this->indexing->actionDirective($this->request->getFullActionName());
            if ($directive !== '') {
                $output['robots'] = $directive;
            }
        }
        $target = $this->indexing->apply($head, $store, $context, $output);
        if (isset($output['title'])) {
            $head->getTitle()->set($output['title']);
            if ($this->config->flag('general/exact_title') || $this->title->manages($head->getTitle())) {
                $this->title->replace($head->getTitle(), $output['title']);
            }
            $head->setMetaTitle($head->getTitle()->get());
        }
        foreach (['description', 'keywords'] as $key) {
            if (isset($output[$key])) {
                $head->setMetadata($key, $output[$key]);
            }
        }
        $heading = $layout->getBlock('page.main.title');
        if ($heading && isset($output['h1'])) {
            $heading->setPageTitle($output['h1']);
        }
        if (!$entity) {
            return;
        }
        if ($type === 'product' || $type === 'category' || $type === 'filtered') {
            foreach (['body' => 'description', 'short' => 'short_description', 'alt' => 'image_label'] as $key => $attr) {
                if (isset($output[$key])) {
                    $entity->setData($attr, htmlspecialchars($output[$key], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                }
            }
        }
        $storeId = (int) $store->getId();
        if ($type === 'product') {
            $gallery = $entity->getMediaGalleryImages() ?: [];
            $images = [];
            foreach ($gallery as $image) {
                $roles = array_values(array_filter(
                    ['image', 'small_image', 'thumbnail', 'swatch_image'],
                    static fn($role) => $entity->getData($role) === $image->getFile()
                ));
                $images[] = [
                    'file' => (string) $image->getFile(), 'label' => (string) $image->getLabel(),
                    'position' => (int) $image->getPosition(), 'roles' => $roles
                ];
            }
            $labels = $this->composer->galleryLabels($context, $data, $images, $storeId, $output['alt'] ?? null);
            foreach ($gallery as $image) {
                if (isset($labels[$image->getFile()])) {
                    $image->setLabel($labels[$image->getFile()]);
                }
            }
        }
        if (!empty($output['cms_block']) && $layout->isContainer('content')) {
            $layout->addBlock(\Magento\Cms\Block\BlockByIdentifier::class, 'kramkit.seo.content', 'content')
                ->setData('identifier', $output['cms_block']);
        }
        if (in_array($type, ['home', 'cms'], true) && isset($output['body'])) {
            $block = $layout->getBlock('cms_page');
            if ($block instanceof \Magento\Cms\Block\Page && $block->getPage()->getId() == $entity->getId()) {
                $block->getPage()->setContent(htmlspecialchars($output['body'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            }
        }
        $context['product_schema'] = $output['product_schema'] ?? '';
        $context['robots'] = (string) $head->getRobots();
        if ($this->questions->forPage($storeId, $type, (int) $entity->getId(), $this->request->getOriginalPathInfo())) {
            $context['faq'] = [];
        }
        if ($this->markup->needsListing($store, $context)) {
            $list = $layout->getBlock('category.products.list');
            $toolbar = $layout->getBlock('product_list_toolbar');
            if ($list && $toolbar) {
                $items = clone $list->getLoadedProductCollection();
                (clone $toolbar)->setCollection($items);
                $context['items'] = $items;
            }
        }
        $extra = $this->markup->prepare($head, $entity, $store, $context, $target);
        $header = $this->config->flag('llms_extra/header', $storeId);
        $schema = $this->config->flag('llms_extra/jsonld', $storeId);
        if ($header || $schema) {
            $links = [];
            foreach ($this->discovery->urls($storeId) as $document) {
                if ($header) {
                    $links[] = '<' . $document . '>; rel="alternate"; type="text/plain"';
                }
                if ($schema) {
                    $extra['json'][] = [
                        '@type' => 'Dataset', '@id' => $document, 'url' => $document,
                        'name' => $store->getName() . ' ' . basename($document), 'encodingFormat' => 'text/plain'
                    ];
                }
            }
            if ($links) {
                $result->setHeader('Link', implode(', ', $links), false);
            }
        }
        if ($extra['analytics'] && $layout->isContainer('before.body.end')) {
            $layout->addBlock(Template::class, 'kramkit.seo.analytics', 'before.body.end')
                ->setTemplate('KramKit_SeoSuite::markup-analytics.phtml')->setData('tracking', $extra['analytics']);
        }
        if ($extra['facebook_app_id'] !== '' && $layout->getBlock('head.additional')) {
            $layout->getBlock('head.additional')->addChild('kramkit.seo.fb', Template::class, [
                'template' => 'KramKit_SeoSuite::facebook.phtml', 'app_id' => $extra['facebook_app_id']
            ]);
        }
        if ($extra['replace_product_og']) {
            $layout->unsetElement('opengraph.general');
            if ($extra['public_offer'] && in_array($entity->getTypeId(), ['simple', 'virtual', 'downloadable'], true)
                && $entity->getCanShowPrice() !== false && $layout->getBlock('head.additional')) {
                $price = $entity->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
                if (is_numeric($price) && is_finite((float) $price) && $price >= 0) {
                    $layout->getBlock('head.additional')->addChild('kramkit.seo.price', Template::class, [
                        'template' => 'KramKit_SeoSuite::price.phtml', 'price' => $price,
                        'currency' => $store->getCurrentCurrencyCode()
                    ]);
                }
            }
        }
        // Render FAQ markup next to its visible content so cached widgets can share one FAQPage.
        $faqNode = [];
        if ($extra['faq']) {
            foreach ($extra['json'] as $index => $node) {
                if ($node['@type'] === 'FAQPage') {
                    $faqNode = $node;
                    unset($extra['json'][$index]);
                    break;
                }
            }
            $extra['json'] = array_values($extra['json']);
        }
        if ($extra['json'] && $layout->getBlock('head.additional')) {
            if ($extra['breadcrumb_graph'] && $layout->getBlock('breadcrumbs')) {
                $layout->getBlock('breadcrumbs')->setData('skip_ld_json_schema', true);
            }
            $this->markup->activateNativeMarkupPolicy($entity, $store, $extra);
            $layout->getBlock('head.additional')->addChild('kramkit.seo.schema', Template::class, [
                'template' => 'KramKit_SeoSuite::schema.phtml', 'graph' => $extra['json']
            ]);
        }
        if ($extra['faq'] && $layout->isContainer('content')) {
            $layout->addBlock(Template::class, 'kramkit.seo.faq', 'content')
                ->setTemplate('KramKit_SeoSuite::faq.phtml')->setData('questions', $extra['faq'])->setData('schema', $faqNode);
        }
    }
}
