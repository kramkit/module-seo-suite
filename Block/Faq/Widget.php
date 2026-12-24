<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Faq;

use Magento\Widget\Block\BlockInterface;

class Widget extends Accordion implements BlockInterface
{
    protected $_template = 'KramKit_SeoSuite::faq/accordion.phtml';

    public function entries(): array
    {
        $id = filter_var($this->getData('faq_group_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id !== false ? $this->questions->forBlock($this->storeId(), $id) : [];
    }

    public function askUrl(array $rows = []): string
    {
        return '';
    }
}
