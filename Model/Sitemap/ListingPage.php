<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

final class ListingPage
{
    /** @param list<array{title: string, url: string}> $links */
    public function __construct(
        public readonly Section $section,
        public readonly int $number,
        public readonly int $lastPage,
        public readonly array $links
    ) {
    }
}
