<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use DOMDocument;
use DOMXPath;
use KramKit\SeoSuite\Model\Link\StorePath;
use RuntimeException;

final class Rendered
{
    public function __construct(private readonly StorePath $paths)
    {
    }

    /** Read only a local urlset. An index must be checked one part at a time. */
    public function locations(string $file): array
    {
        if (
            !stream_is_local($file) || str_contains($file, '://') || !is_file($file)
            || !is_readable($file) || filesize($file) > 52428800
        ) {
            throw new RuntimeException('Select a readable local XML sitemap of at most 50 MiB.');
        }
        $doc = new DOMDocument();
        if (
            !@$doc->load($file, LIBXML_NONET | LIBXML_COMPACT) || $doc->doctype
            || $doc->documentElement->localName !== 'urlset'
        ) {
            throw new RuntimeException('Expected a valid XML urlset without a DTD.');
        }
        $urls = [];
        $xpath = new DOMXPath($doc);
        $nodes = $xpath->query('/*/*[local-name()="url"]');
        foreach ($nodes as $node) {
            $locations = $xpath->query('./*[local-name()="loc"]', $node);
            if ($locations->length !== 1 || !trim($locations->item(0)->textContent)) {
                throw new RuntimeException('Expected one location for every URL.');
            }
            $urls[] = trim($locations->item(0)->textContent);
        }
        if (!$urls || count($urls) > 50000 || count(array_unique($urls)) !== count($urls)) {
            throw new RuntimeException('Expected 1 to 50000 unique sitemap URLs.');
        }
        return $urls;
    }

    public function check(string $base, string $url): array
    {
        if (!str_starts_with($url, $base) || !$this->paths->isPublic('/' . substr($url, strlen($base)))) {
            return ['outside_public_store_paths'];
        }
        $curl = curl_init($url);
        $html = '';
        curl_setopt_array($curl, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'KramKit SEO store verification',
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$html): int {
                if (strlen($html) + strlen($chunk) > 5242880) {
                    return 0;
                }
                $html .= $chunk;
                return strlen($chunk);
            }
        ]);
        if (!curl_exec($curl)) {
            return ['fetch_error_' . curl_errno($curl)];
        }
        $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($code !== 200) {
            return ['http_' . $code];
        }
        if (!str_starts_with(strtolower((string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE)), 'text/html')) {
            return ['not_html'];
        }
        return $this->inspect($url, $html);
    }

    public function inspect(string $url, string $html): array
    {
        $doc = new DOMDocument();
        if (!$html || !@$doc->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_COMPACT)) {
            return ['invalid_html'];
        }
        $xpath = new DOMXPath($doc);
        $issues = [];
        foreach (['title' => '//head/title', 'h1' => '//body//h1'] as $field => $query) {
            $nodes = $xpath->query($query);
            if ($nodes->length !== 1 || trim($nodes->item(0)->textContent) === '') {
                $issues[] = 'check_' . $field;
            }
        }
        $links = $xpath->query('//head/link[@rel="canonical"]/@href');
        if ($links->length !== 1) {
            $issues[] = 'canonical_count_' . $links->length;
        } elseif ($links->item(0)->nodeValue !== $url) {
            $issues[] = 'other_canonical';
        }
        foreach ($xpath->query('//head/meta[@name="robots"]/@content') as $robots) {
            if (preg_match('/\b(?:noindex|none)\b/i', $robots->nodeValue)) {
                $issues[] = 'noindex';
                break;
            }
        }
        $languages = [];
        foreach ($xpath->query('//head/link[@rel="alternate" and @hreflang]') as $link) {
            $language = strtolower($link->getAttribute('hreflang'));
            if (isset($languages[$language])) {
                $issues[] = 'duplicate_language';
            }
            $languages[$language] = $link->getAttribute('href');
        }
        unset($languages['x-default']);
        if ($languages && !in_array($url, $languages, true)) {
            $issues[] = 'missing_self_language';
        }
        foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
            json_decode($script->textContent);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $issues[] = 'invalid_json_ld';
            }
        }
        return array_values(array_unique($issues));
    }
}
