<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Generator;
use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Alternates;
use KramKit\SeoSuite\Model\Url\Address;
use Magento\Framework\App\Area;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Sitemap\Model\ResourceModel\Catalog\Batch\ProductFactory;
use Magento\Sitemap\Model\ResourceModel\Catalog\CategoryFactory;
use Magento\Sitemap\Model\ResourceModel\Cms\PageFactory;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\Store;
use XMLWriter;

class RichXml
{
    public const MAX_URLS = 50000;
    public const MAX_BYTES = 52428800;

    public function __construct(
        private readonly Config $config,
        private readonly CategoryFactory $categories,
        private readonly ProductFactory $products,
        private readonly PageFactory $pages,
        private readonly Alternates $alternates,
        private readonly XmlEligibility $eligibility,
        private readonly AdditionalMetadata $metadata,
        private readonly AdditionalUrls $additionalUrls,
        private readonly Address $address,
        private readonly Stylesheet $stylesheet,
        private readonly VideoEntries $videos,
        private readonly Emulation $emulation
    ) {
    }

    /** @param resource $output */
    public function export(Store $store, $output, ?string $stylesheet = null): void
    {
        foreach ($this->parts($store, $stylesheet) as $index => $file) {
            if ($index > 0) {
                throw new LocalizedException(__('This sitemap needs multiple files. Use --publish to create an index.'));
            }
            rewind($file);
            if (stream_copy_to_stream($file, $output) === false) {
                throw new LocalizedException(__('The XML export could not be written within the sitemap file limits.'));
            }
        }
    }

    /** @return Generator<int, resource> */
    public function parts(Store $store, ?string $stylesheet = null): Generator
    {
        $storeId = (int) $store->getId();
        if (
            !$store->isActive() || !$this->config->enabled($storeId) || !$this->config->flag('sitemap/xml', $storeId)
            || !$this->config->flag('sitemap/xml_rich', $storeId)
        ) {
            throw new LocalizedException(__('Rich XML sitemap export is disabled for this store view.'));
        }

        $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
        try {
            $instruction = $this->stylesheet->enabled($storeId)
                ? $this->stylesheet->instruction($stylesheet ?? $this->stylesheet->url()) : null;
            yield from XmlParts::split($this->entries($store), $instruction);
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }
    }

    /** @return Generator<string> */
    private function entries(Store $store): Generator
    {
        $storeId = (int) $store->getId();
        $base = rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_LINK, $store->isFrontUrlSecure()), '/') . '/';
        $withAlternates = $this->config->flag('sitemap/xml_rich_hreflang', $storeId);
        $withVideo = $this->config->flag('sitemap/xml_rich_video', $storeId);
        $withTargetStore = $this->config->value('indexing/target_store', $storeId) !== '';
        $withParentTarget = $this->config->flag('indexing/parent', $storeId);
        $excluded = $this->additionalUrls->excluded($storeId);
        $extras = $this->additionalUrls->get($storeId);
        $standalone = $this->eligibility->standalone(array_diff_key($extras + ['' => ''], $excluded), $storeId);
        $extraMetadata = $this->metadata->forStore($storeId);
        $writer = new XMLWriter();
        $writer->openMemory();
        $seen = [];

        foreach ($this->items($storeId, $standalone) as [$type, $item]) {
            $path = Paths::key((string) $item->getUrl());
            $url = $path === '' ? $this->address->format($base, $storeId) : $base . $path;
            if (isset($excluded[$path]) || isset($seen[$path]) || !self::webUrl($url)) {
                continue;
            }

            $context = ['type' => $type, 'id' => (int) $item->getId(), 'path' => '/' . $path, 'identifier' => $path];
            if (
                $type !== 'extra' && ($withTargetStore || ($withParentTarget && $type === 'product'))
                && $this->alternates->main($context, $store, $url) !== $url
            ) {
                continue;
            }
            $seen[$path] = true;

            $writer->startElement('url');
            $writer->writeElement('loc', $url);
            if ($item->getUpdatedAt() && ($timestamp = strtotime((string) $item->getUpdatedAt())) !== false) {
                $writer->writeElement('lastmod', gmdate('Y-m-d', $timestamp));
            }
            if ($type === 'extra') {
                $writer->writeElement('changefreq', $extraMetadata['changeFrequency']);
                $writer->writeElement('priority', $extraMetadata['priority']);
            }
            if ($withAlternates && $type !== 'extra') {
                $this->writeAlternates($writer, $this->alternates->links($context, $store, $url));
            }
            $this->writeImages($writer, $item);
            if ($withVideo && $type === 'product') {
                $this->writeVideos($writer, $this->videos->get((int) $item->getId(), $storeId));
            }
            $writer->endElement();
            yield $writer->outputMemory();
        }
    }

    /** @return Generator<array{string, DataObject}> */
    private function items(int $storeId, array $extras): Generator
    {
        if (isset($extras[''])) {
            yield ['home', new DataObject(['url' => ''])];
            unset($extras['']);
        }
        foreach ($this->categories->create()->getCollection($storeId) ?: [] as $item) {
            yield ['category', $item];
        }
        foreach ($this->pages->create()->getCollection($storeId) as $item) {
            yield ['cms', $item];
        }
        foreach ($this->products->create()->getCollection($storeId) ?: [] as $item) {
            yield ['product', $item];
        }
        foreach ($extras as $path) {
            yield ['extra', new DataObject(['url' => $path])];
        }
    }

    private function writeAlternates(XMLWriter $writer, array $links): void
    {
        foreach ($links as $language => $href) {
            if (
                !preg_match('/^(?:[a-z]{2,3}(?:-[A-Z][a-z]{3})?(?:-[A-Z]{2})?|x-default)$/D', (string) $language)
                || !self::webUrl($href)
            ) {
                continue;
            }
            $writer->startElement('xhtml:link');
            $writer->writeAttribute('rel', 'alternate');
            $writer->writeAttribute('hreflang', $language);
            $writer->writeAttribute('href', $href);
            $writer->endElement();
        }
    }

    private function writeImages(XMLWriter $writer, DataObject $item): void
    {
        $images = $item->getImages();
        foreach ($images instanceof DataObject ? $images->getCollection() : [] as $image) {
            $url = (string) $image->getUrl();
            if (self::webUrl($url)) {
                $writer->startElement('image:image');
                $writer->writeElement('image:loc', $url);
                $writer->endElement();
            }
        }
    }

    private function writeVideos(XMLWriter $writer, array $videos): void
    {
        foreach ($videos as $video) {
            $writer->startElement('video:video');
            $writer->writeElement('video:thumbnail_loc', $video['thumbnail']);
            $writer->writeElement('video:title', $video['title']);
            $writer->writeElement('video:description', $video['description']);
            $writer->writeElement('video:player_loc', $video['player']);
            $writer->endElement();
        }
    }

    public static function webUrl(string $url): bool
    {
        if (!preg_match('~^https?://[^<>\s\\x5C]+$~iuD', $url)) {
            return false;
        }
        $parts = parse_url($url);
        return !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
    }
}
