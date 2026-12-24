<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Document;

use KramKit\SeoSuite\Model\Llms\Document;
use KramKit\SeoSuite\Model\Llms\Metrics;
use KramKit\SeoSuite\Model\Llms\Publisher;
use KramKit\SeoSuite\Model\Llms\Settings;
use KramKit\SeoSuite\Model\Llms\PublicationStorage;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly PublicationStorage $storage,
        private readonly Metrics $metrics,
        private readonly StoreManagerInterface $stores,
        private readonly Http $request,
        private readonly RawFactory $results
    ) {
    }

    public function execute(): Raw
    {
        $result = $this->results->create();
        $store = $this->stores->getStore();
        $storeId = (int) $store->getId();
        $document = Document::tryFrom((string) $this->request->getAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS));
        if ($document === null || !$this->settings->enabled($storeId, $document)) {
            return $this->missing($result);
        }

        $snapshot = $this->storage->get($storeId, false, $document);
        $body = $snapshot['documents'][$document->value] ?? null;
        if (
            !is_string($body)
            || $snapshot['fingerprint'] !== $this->settings->fingerprint($storeId, Publisher::baseUrl($store))
        ) {
            return $this->missing($result);
        }

        $etag = 'W/"' . hash('sha256', $body) . '"';
        $result->setHeader('Content-Type', $document->contentType(), true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            ->setHeader('Cache-Control', 'public, max-age=0, must-revalidate', true)
            ->setHeader('ETag', $etag, true);
        $compress = $this->settings->flag('gzip', $storeId);
        if ($compress) {
            $result->setHeader('Vary', 'Accept-Encoding', false);
        }
        $notModified = $this->notModified($etag);
        if ($this->settings->flag('statistics', $storeId)) {
            $this->metrics->observe(
                $storeId,
                $document,
                $this->request->isHead(),
                $notModified,
                (string) $this->request->getHeader('User-Agent')
            );
        }
        if ($notModified) {
            return $result->setHttpResponseCode(304)->setContents('');
        }
        if ($compress && self::acceptsGzip((string) $this->request->getHeader('Accept-Encoding'))
            && !ini_get('zlib.output_compression')) {
            $encoded = gzencode($body, 6);
            if ($encoded !== false) {
                $body = $encoded;
                $result->setHeader('Content-Encoding', 'gzip', true);
            }
        }
        return $result->setContents($this->request->isHead() ? '' : $body);
    }

    public static function acceptsGzip(string $header): bool
    {
        foreach (explode(',', strtolower($header)) as $entry) {
            if (preg_match('/^\s*gzip\s*(?:;\s*q=([01](?:\.[0-9]{0,3})?))?\s*$/D', $entry, $match)) {
                return (float) ($match[1] ?? 1) > 0;
            }
        }
        return false;
    }

    private function missing(Raw $result): Raw
    {
        return $result->setHttpResponseCode(404)
            ->setHeader('Content-Type', 'text/plain; charset=UTF-8', true)
            ->setHeader('Cache-Control', 'no-store', true)
            ->setContents($this->request->isHead() ? '' : "Not found\n");
    }

    private function notModified(string $etag): bool
    {
        $header = (string) $this->request->getHeader('If-None-Match');
        foreach (explode(',', $header) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '*' || $candidate === $etag || $candidate === substr($etag, 2)) {
                return true;
            }
        }
        return false;
    }
}
