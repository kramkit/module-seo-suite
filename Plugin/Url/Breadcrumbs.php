<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Url;

use KramKit\SeoSuite\Model\Url\CategoryBreadcrumbs;
use Magento\Catalog\Helper\Data;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;

final class Breadcrumbs
{
    public function __construct(
        private readonly Http $request,
        private readonly CategoryBreadcrumbs $breadcrumbs
    ) {
    }

    public function aroundGetBreadcrumbPath(Data $subject, callable $proceed): array
    {
        if ($this->request->getFullActionName() === 'catalog_product_view' && $subject->getProduct() instanceof Product) {
            try {
                $path = $this->breadcrumbs->trail($subject->getProduct(), (int) $subject->getCategory()?->getId());
                if ($path !== null) {
                    return $path;
                }
            } catch (LocalizedException) {
                // Magento still has its original category context.
            }
        }

        return $proceed();
    }
}
