<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Model\Extensions\Feedback as Sender;
use KramKit\SeoSuite\Model\Extensions\Notices;
use Magento\Backend\Block\Template;

class Feedback extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Sender $sender,
        private readonly Notices $notices,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function recipient(): string
    {
        return $this->sender->recipient();
    }

    public function installed(): array
    {
        return $this->notices->installed();
    }
}
