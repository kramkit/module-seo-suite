<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Map;

use KramKit\SeoSuite\Block\Sitemap\Directory;
use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Sitemap\HtmlOptions;
use KramKit\SeoSuite\Model\Sitemap\Listing;
use KramKit\SeoSuite\Model\Sitemap\ManualLinks;
use KramKit\SeoSuite\Model\Sitemap\Section;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Listing $listing,
        private readonly HtmlOptions $options,
        private readonly ManualLinks $manualLinks,
        private readonly StoreManagerInterface $stores,
        private readonly RequestInterface $request,
        private readonly PageFactory $pageFactory,
        private readonly ForwardFactory $forwardFactory
    ) {
    }

    public function execute(): Page|Forward
    {
        $store = $this->stores->getStore();
        $storeId = (int) $store->getId();
        if (!$this->config->enabled($storeId) || !$this->config->flag('sitemap/html', $storeId)) {
            return $this->forwardFactory->create()->forward('noroute');
        }

        $sections = $this->options->sections($storeId);
        if ($sections === []) {
            return $this->forwardFactory->create()->forward('noroute');
        }
        $requestedSection = $this->request->getParam('section', $sections[0]->value);
        $section = is_string($requestedSection) ? Section::tryFrom($requestedSection) : null;
        $requestedPage = $this->request->getParam('p', '1');
        $pageNumber = is_scalar($requestedPage)
            ? filter_var($requestedPage, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if (!in_array($section, $sections, true) || $pageNumber === false) {
            return $this->forwardFactory->create()->forward('noroute');
        }

        $listingPage = $this->listing->getPage($section, $pageNumber, $storeId, (int) $store->getRootCategoryId());
        if ($listingPage === null) {
            return $this->forwardFactory->create()->forward('noroute');
        }

        $page = $this->pageFactory->create();
        $pageConfig = $page->getConfig();
        $title = trim($this->config->value('sitemap/html_title', $storeId));
        $pageConfig->getTitle()->set($title !== '' ? $title : __('Sitemap'));
        $pageConfig->setDescription($this->config->value('sitemap/html_description', $storeId));
        $pageConfig->setKeywords($this->config->value('sitemap/html_keywords', $storeId));
        $block = $page->getLayout()->getBlock(Directory::NAME);
        if ($block instanceof Directory) {
            $block->setListingPage($listingPage);
            $block->setData('sections', $sections);
            $block->setData('additional_links', $this->manualLinks->get(
                $this->config->value('sitemap/html_links', $storeId),
                $storeId,
                true
            ));
            if ($this->config->flag('sitemap/html_stores', $storeId)) {
                $block->setData('store_links', $this->getStoreLinks((int) $store->getWebsiteId(), $storeId));
            }
        }
        return $page;
    }

    /** @return list<array{title: string, url: string}> */
    private function getStoreLinks(int $websiteId, int $currentStoreId): array
    {
        $links = [];
        foreach ($this->stores->getStores() as $store) {
            $storeId = (int) $store->getId();
            if (
                $storeId !== $currentStoreId && (int) $store->getWebsiteId() === $websiteId
                && $store->isActive() && $this->config->enabled($storeId) && $this->config->flag('sitemap/html', $storeId)
            ) {
                $links[] = [
                    'title' => (string) $store->getName(),
                    'url' => $store->getUrl('kramkitseo/map/index', ['_nosid' => true, '_scope_to_url' => true]),
                ];
            }
        }
        return $links;
    }
}
