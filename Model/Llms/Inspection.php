<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

use Magento\Store\Model\Store;

final class Inspection
{
    public function __construct(
        private readonly PublicationStorage $storage,
        private readonly Settings $settings,
        private readonly Metrics $metrics,
        private readonly Publisher $publisher
    ) {
    }

    public function report(Store $store, Document $document, bool $preview = false): array
    {
        $id = (int) $store->getId();
        $version = $this->storage->get($id, false, $document);
        $previous = $this->storage->get($id, true, $document);
        $fingerprint = $this->settings->fingerprint($id, Publisher::baseUrl($store));
        $enabled = $this->settings->enabled($id, $document);
        $text = $version['documents'][$document->value] ?? '';
        $status = match (true) {
            !$enabled => 'disabled',
            !$version || $text === '' => 'missing',
            $version['fingerprint'] !== $fingerprint => 'stale',
            !empty($version['pending']) => 'queued',
            default => 'published'
        };
        $old = $previous['documents'][$document->value] ?? '';
        if ($preview && $enabled) {
            $old = $text;
            $text = $this->publisher->preview($store)[$document->value] ?? '';
        }
        return [
            'status' => $status, 'bytes' => strlen($text), 'sha256' => hash('sha256', $text),
            'generated' => $version ? gmdate(DATE_ATOM, $version['created']) : '',
            'url' => Publisher::baseUrl($store) . $document->value,
            'content' => $text, 'changes' => self::difference($old, $text), 'metrics' => $this->metrics->get($id)
        ];
    }

    public static function difference(string $before, string $after): array
    {
        $old = array_flip(array_filter(explode("\n", $before), 'strlen'));
        $new = array_flip(array_filter(explode("\n", $after), 'strlen'));
        $added = array_diff_key($new, $old);
        $removed = array_diff_key($old, $new);
        return [
            'added' => count($added), 'removed' => count($removed),
            'new_lines' => array_slice(array_keys($added), 0, 100),
            'old_lines' => array_slice(array_keys($removed), 0, 100)
        ];
    }
}
