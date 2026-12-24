<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Faq;

use KramKit\SeoSuite\Model\Faq\Fields;
use KramKit\SeoSuite\Model\Faq\Participation;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;

class Voting extends Template
{
    public function __construct(
        Context $context,
        private readonly Participation $participation,
        private readonly StoreManagerInterface $stores,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function answerId(): int
    {
        return Fields::id($this->getRequest()->getParam('answer'));
    }

    public function counts(): array
    {
        return $this->participation->counts((int) $this->stores->getStore()->getId(), $this->answerId());
    }
}
