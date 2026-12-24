<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Model\Impact\OptionLabels;
use KramKit\SeoSuite\Model\Impact\Preview;
use KramKit\SeoSuite\Model\Page\ProductConditions;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Helper\SecureHtmlRenderer;

class RuleEditor extends Field
{
    protected const EDITOR = 'KramKit_SeoSuite/js/rules';

    public function __construct(
        Context $context,
        private readonly ProductConditions $conditions,
        private readonly OptionLabels $labels,
        SecureHtmlRenderer $secureRenderer,
        array $data = []
    ) {
        parent::__construct($context, $data, $secureRenderer);
    }

    protected function _getElementHtml(AbstractElement $element)
    {
        $field = $element->getHtmlId();
        $config = ['field' => $field];
        $preview = '';
        if (static::EDITOR === self::EDITOR) {
            $config['attributes'] = $this->labels->attach(
                $this->conditions->options(),
                (int) $this->getRequest()->getParam('store')
            );
            if ($this->_authorization->isAllowed('KramKit_SeoSuite::audit')) {
                $preview = $this->preview($field);
            }
        }
        return $this->mount(static::EDITOR, $config) . parent::_getElementHtml($element) . $preview;
    }

    private function preview(string $field): string
    {
        $scope = (int) $this->getRequest()->getParam('store');
        $website = (int) $this->getRequest()->getParam('website');
        $stores = [];
        foreach ($this->_storeManager->getStores() as $store) {
            if (
                !$store->isActive() || ($scope && $scope !== (int) $store->getId())
                || ($website && $website !== (int) $store->getWebsiteId())
            ) {
                continue;
            }
            $stores[] = ['id' => (int) $store->getId(), 'name' => $store->getName() . ' [' . $store->getCode() . ']'];
        }
        return $stores ? $this->mount('KramKit_SeoSuite/js/impact', [
            'field' => $field,
            'stores' => $stores,
            'size' => Preview::SIZE,
            'url' => $this->getUrl('kramkitseo/impact/preview'),
            'repairUrl' => $this->_authorization->isAllowed('KramKit_SeoSuite::templates')
                ? $this->getUrl('kramkitseo/templates/index') : '',
        ]) : '';
    }

    private function mount(string $module, array $config): string
    {
        $json = json_encode([$module => $config], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        return '<div data-mage-init="' . $this->escapeHtmlAttr($json) . '"></div>';
    }
}
