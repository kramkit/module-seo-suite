<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Markup;

use KramKit\SeoSuite\Model\Page\Markup\Microdata;
use Magento\Catalog\Model\Product;

final class ReviewSummary
{
    public function __construct(private readonly Microdata $microdata)
    {
    }

    public function afterGetReviewsSummaryHtml(object $subject, mixed $html, mixed $product): mixed
    {
        return is_string($html) && $product instanceof Product
            ? $this->microdata->reviews((int) $product->getId(), $html) : $html;
    }
}
