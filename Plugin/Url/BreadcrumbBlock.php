<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Url;

use KramKit\SeoSuite\Model\Url\CategoryBreadcrumbs;
use Magento\Catalog\Helper\Data;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Theme\Block\Html\Breadcrumbs;

final class BreadcrumbBlock
{
    private const PRODUCT_TEMPLATES = [
        'Magento_Catalog::product/breadcrumbs.phtml',
        'Magento_Catalog::product/view/breadcrumbs.phtml',
    ];

    public function __construct(
        private readonly Http $request,
        private readonly Data $catalog,
        private readonly CategoryBreadcrumbs $breadcrumbs,
        private readonly UrlInterface $urls
    ) {
    }

    public function beforeToHtml(Breadcrumbs $subject): void
    {
        if (
            $this->request->getFullActionName() !== 'catalog_product_view'
            || $subject->getNameInLayout() !== 'breadcrumbs'
            || !in_array($subject->getTemplate(), self::PRODUCT_TEMPLATES, true)
        ) {
            return;
        }

        $product = $this->catalog->getProduct();
        if (!$product instanceof Product) {
            return;
        }

        try {
            $path = $this->breadcrumbs->trail($product, (int) $this->catalog->getCategory()?->getId());
        } catch (LocalizedException) {
            return;
        }

        if ($path !== null) {
            $subject->addCrumb('home', [
                'label' => __('Home'),
                'title' => __('Go to Home Page'),
                'link' => $this->urls->getBaseUrl(),
            ]);
            foreach ($path as $name => $crumb) {
                $subject->addCrumb($name, $crumb);
            }
            $subject->setTemplate('Magento_Theme::html/breadcrumbs.phtml');
        }
    }
}
