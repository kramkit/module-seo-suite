<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Magento\Framework\Exception\LocalizedException;
use XMLReader;

class XmlDocumentValidator
{
    public const NAMESPACE_URI = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    /** @param resource $file */
    public function validate($file, string $base): int
    {
        return $this->withReader($file, fn (XMLReader $reader): int => $this->inspect($reader, rtrim($base, '/')));
    }

    /** @param resource $file @return list<string>|null */
    public function indexParts($file, string $indexUrl): ?array
    {
        return $this->withReader($file, function (XMLReader $reader) use ($indexUrl): ?array {
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE || $reader->nodeType === XMLReader::ENTITY_REF) {
                    $this->invalid();
                }
                if ($reader->nodeType === XMLReader::ELEMENT) {
                    if ($reader->localName === 'urlset' && $reader->namespaceURI === self::NAMESPACE_URI) {
                        return null;
                    }
                    if ($reader->localName === 'sitemapindex' && $reader->namespaceURI === self::NAMESPACE_URI) {
                        return $this->readIndex($reader, $indexUrl);
                    }
                    break;
                }
            }
            $this->invalid();
        });
    }

    /** @param resource $file */
    private function withReader($file, callable $inspect): mixed
    {
        fflush($file);
        $size = fstat($file)['size'] ?? 0;
        if ($size < 1 || $size > RichXml::MAX_BYTES) {
            throw new LocalizedException(__('The XML sitemap exceeds the allowed size or is empty.'));
        }

        $path = stream_get_meta_data($file)['uri'];
        $previousErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader();
        try {
            if (!$reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new LocalizedException(__('The XML sitemap could not be opened for validation.'));
            }
            return $inspect($reader);
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }

    private function inspect(XMLReader $reader, string $base): int
    {
        $count = 0;
        $hasRoot = false;
        $hasLocation = false;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::DOC_TYPE || $reader->nodeType === XMLReader::ENTITY_REF) {
                $this->invalid();
            }

            if ($reader->depth === 0 && $reader->nodeType === XMLReader::ELEMENT) {
                if ($hasRoot || $reader->localName !== 'urlset' || $reader->namespaceURI !== self::NAMESPACE_URI) {
                    $this->invalid();
                }
                $hasRoot = true;
            } elseif ($reader->depth === 1 && $reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->localName !== 'url' || $reader->namespaceURI !== self::NAMESPACE_URI || $reader->isEmptyElement) {
                    $this->invalid();
                }
                $hasLocation = false;
            } elseif (
                $reader->depth === 2 && $reader->nodeType === XMLReader::ELEMENT
                && $reader->localName === 'loc' && $reader->namespaceURI === self::NAMESPACE_URI
            ) {
                $url = $this->location($reader);
                if (
                    $hasLocation || strlen($url) >= 2048 || !RichXml::webUrl($url)
                    || ($url !== $base && !str_starts_with($url, $base . '/'))
                ) {
                    throw new LocalizedException(__('The XML sitemap contains an invalid URL for this store view.'));
                }
                $hasLocation = true;
            } elseif ($reader->depth === 1 && $reader->nodeType === XMLReader::END_ELEMENT) {
                if (!$hasLocation || ++$count > RichXml::MAX_URLS) {
                    $this->invalid();
                }
            }
        }

        if (!$hasRoot || $count === 0 || libxml_get_errors() !== []) {
            $this->invalid();
        }
        return $count;
    }

    /** @return list<string> */
    private function readIndex(XMLReader $reader, string $indexUrl): array
    {
        $prefix = preg_quote(substr($indexUrl, 0, -4), '~');
        $locations = [];
        $generation = null;
        $location = null;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::DOC_TYPE || $reader->nodeType === XMLReader::ENTITY_REF) {
                $this->invalid();
            }
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->namespaceURI !== self::NAMESPACE_URI || $reader->isEmptyElement) {
                    $this->invalid();
                }
                if ($reader->depth === 1 && $reader->localName === 'sitemap') {
                    $location = null;
                } elseif ($reader->depth === 2 && $reader->localName === 'loc' && $location === null) {
                    $location = $this->location($reader);
                } else {
                    $this->invalid();
                }
            } elseif ($reader->depth === 1 && $reader->nodeType === XMLReader::END_ELEMENT) {
                if (
                    $location === null || !preg_match('~\A' . $prefix . '-([0-9]{10}-[a-f0-9]{16})-([1-9][0-9]{0,4})\.xml\z~D', $location, $match)
                    || ($generation !== null && $generation !== $match[1])
                    || (int) $match[2] !== count($locations) + 1
                    || count($locations) === RichXml::MAX_URLS
                ) {
                    throw new LocalizedException(__('The XML sitemap index contains an invalid part URL.'));
                }
                $generation = $match[1];
                $locations[] = basename($location);
            }
        }
        if ($locations === [] || libxml_get_errors() !== []) {
            $this->invalid();
        }
        return $locations;
    }

    private function location(XMLReader $reader): string
    {
        if ($reader->isEmptyElement) {
            $this->invalid();
        }
        $value = '';
        while ($reader->read()) {
            if ($reader->depth === 2 && $reader->nodeType === XMLReader::END_ELEMENT) {
                return $value;
            }
            if (!in_array($reader->nodeType, [XMLReader::TEXT, XMLReader::CDATA], true)) {
                $this->invalid();
            }
            $value .= $reader->value;
            if (strlen($value) >= 2048) {
                $this->invalid();
            }
        }
        $this->invalid();
    }

    private function invalid(): never
    {
        throw new LocalizedException(__('The XML sitemap must contain a valid URL set with at most 50,000 URLs.'));
    }
}
