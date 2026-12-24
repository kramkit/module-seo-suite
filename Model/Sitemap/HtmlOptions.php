<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use KramKit\SeoSuite\Model\Config;

class HtmlOptions
{
    public function __construct(private readonly Config $config)
    {
    }

    /** @return list<Section> */
    public function sections(int $storeId): array
    {
        return array_values(array_filter(
            Section::cases(),
            fn (Section $section): bool => $this->config->value('sitemap/html_show_' . $section->value, $storeId) !== '0'
        ));
    }

    public function sortedByName(int $storeId): bool
    {
        return $this->config->value('sitemap/html_sort', $storeId) === 'name';
    }

    public function depth(int $storeId): int
    {
        return max(0, (int) $this->config->value('sitemap/html_depth', $storeId));
    }

    /** @return list<int> */
    public function excluded(Section $section, int $storeId): array
    {
        return EntityIds::parse($this->config->value('sitemap/html_exclude_' . $section->value, $storeId));
    }
}
