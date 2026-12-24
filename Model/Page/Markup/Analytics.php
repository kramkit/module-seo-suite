<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page\Markup;

use Magento\Store\Model\Store;

final class Analytics
{
    private const SELECTORS = [
        'product' => '.description', 'category' => '.category-description', 'filtered' => '.category-description',
        'cms' => '.cms-content', 'home' => '.cms-content', 'landing' => '.column.main', 'brand' => '.column.main',
    ];

    public function __construct(private readonly Options $options)
    {
    }

    /** @return array{selector: string, action: string, type: string, id: string}|array{} */
    public function settings(Store $store, array $ctx): array
    {
        $value = $this->options->get('analytics', (int) $store->getId());
        $type = $ctx['type'] ?? '';
        if (!($value['enabled'] ?? false) || !isset(self::SELECTORS[$type])) {
            return [];
        }

        $entry = ($value[$type] ?? []) + match ($type) {
            'filtered' => $value['category'] ?? [],
            'brand' => $value['landing'] ?? [],
            default => [],
        };
        if (!($entry['enabled'] ?? false)) {
            return [];
        }

        $id = (int) ($ctx['id'] ?? 0);
        return [
            'selector' => $entry['selector'] ?? self::SELECTORS[$type],
            'action' => $entry['action'] ?? 'click',
            'type' => $type,
            'id' => $type . '-' . ($id > 0 ? (string) $id : substr(hash('sha256', (string) ($ctx['path'] ?? '/')), 0, 16)),
        ];
    }
}
