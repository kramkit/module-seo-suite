<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Model\Extensions\Notices;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class Extensions extends Field
{
    public function __construct(Context $context, private readonly Notices $notices, array $data = [])
    {
        parent::__construct($context, $data);
    }

    protected function _getElementHtml(AbstractElement $element)
    {
        $html = '<ul>';
        foreach ($this->notices->installed() as $name => $details) {
            $html .= '<li><strong>' . $this->escapeHtml($name . ' ' . $details['version']) . '</strong><br>'
                . $this->escapeHtml($details['description']) . '</li>';
        }
        return $html . '</ul><a href="' . $this->escapeUrl($this->getUrl('kramkitseo/feedback/index')) . '">'
            . $this->escapeHtml(__('Review Extension Notices and Feedback')) . '</a>';
    }
}
