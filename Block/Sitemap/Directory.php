<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Sitemap;

use KramKit\SeoSuite\Model\Sitemap\ListingPage;
use KramKit\SeoSuite\Model\Sitemap\Section;
use Magento\Framework\View\Element\Template;

class Directory extends Template
{
    public const NAME = 'kramkit.seosuite.sitemap';

    public function setListingPage(ListingPage $page): void
    {
        $this->setData('listing_page', $page);
    }

    public function getListingPage(): ?ListingPage
    {
        return $this->getData('listing_page');
    }

    public function getSectionUrl(Section $section, int $page = 1): string
    {
        $query = [];
        if ($section !== Section::Categories) {
            $query['section'] = $section->value;
        }
        if ($page > 1) {
            $query['p'] = $page;
        }
        return $this->getUrl('kramkitseo/map/index', ['_query' => $query, '_nosid' => true]);
    }
}
