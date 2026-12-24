<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Model\Audit\PreviewStorage;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

class AuditPreview extends Template
{
    public function __construct(Context $context, private readonly PreviewStorage $storage, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function preview(): array
    {
        return $this->storage->current();
    }
}
