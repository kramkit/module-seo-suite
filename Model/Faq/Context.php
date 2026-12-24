<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use Magento\Cms\Model\Page;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Registry;

class Context
{
    public function __construct(
        private readonly Http $request,
        private readonly Registry $registry,
        private readonly Page $cms
    ) {
    }

    /** @return array{type:string, id:int, path:string}|null */
    public function current(): ?array
    {
        $action = $this->request->getFullActionName();
        if (!in_array($this->request->getMethod(), ['GET', 'HEAD'], true)
            || $this->request->isXmlHttpRequest() || str_starts_with($action, 'kramkitseo_faq_')
            || in_array(strtolower($this->request->getActionName()), ['noroute', 'denied', 'defaultindex'], true)
            || ($action !== 'checkout_cart_index'
                && in_array($this->request->getModuleName(), ['checkout', 'customer', 'sales', 'wishlist'], true))
        ) {
            return null;
        }

        $type = match ($action) {
            'catalog_product_view' => 'product',
            'catalog_category_view' => 'category',
            'cms_page_view', 'cms_index_index' => 'cms',
            default => 'path',
        };
        $model = match ($type) {
            'product' => $this->registry->registry('current_product'),
            'category' => $this->registry->registry('current_category'),
            'cms' => $this->cms,
            default => null,
        };

        return ['type' => $type, 'id' => (int) $model?->getId(), 'path' => $this->request->getOriginalPathInfo()];
    }
}
