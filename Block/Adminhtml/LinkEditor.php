<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Model\Link\RuleCsv;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class LinkEditor extends Field
{
    protected function _getElementHtml(AbstractElement $element)
    {
        $id = (string) $element->getHtmlId();
        $type = substr($id, strlen('kramkit_seo_links_'));
        $config = ['KramKit_SeoSuite/js/links' => [
            'field' => $id, 'columns' => RuleCsv::COLUMNS[$type] ?? [], 'type' => $type
        ]];
        return '<div data-mage-init="' . $this->escapeHtmlAttr(json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES))
            . '"></div>' . parent::_getElementHtml($element);
    }
}
