<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Link;

use KramKit\SeoSuite\Model\Link\Crosslinks;
use Magento\Catalog\Helper\Output;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\Http;

final class Catalog
{
    public function __construct(
        private readonly Crosslinks $links,
        private readonly Http $request
    ) {
    }

    public function afterProductAttribute(
        Output $subject,
        mixed $result,
        mixed $product,
        mixed $attributeHtml,
        string $attributeName
    ): mixed {
        return is_string($result)
            && $product instanceof Product
            && !$this->links->isExcluded($product->getData('kramkit_seo_exclude'))
            && $this->request->getFullActionName() === 'catalog_product_view'
            && (int) $this->request->getParam('id') === (int) $product->getId()
            ? $this->links->apply($result, 'product:' . $attributeName)
            : $result;
    }

    public function afterCategoryAttribute(
        Output $subject,
        mixed $result,
        mixed $category,
        mixed $attributeHtml,
        string $attributeName
    ): mixed {
        return is_string($result)
            && $category instanceof Category
            && !$this->links->isExcluded($category->getData('kramkit_seo_exclude'))
            && $attributeName === 'description'
            && $this->request->getFullActionName() === 'catalog_category_view'
            && (int) $this->request->getParam('id') === (int) $category->getId()
            ? $this->links->apply($result, 'category:description')
            : $result;
    }
}
