<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Faq;

use KramKit\SeoSuite\Model\Faq\Management;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

abstract class WriteAction extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Edit::ADMIN_RESOURCE;

    public function __construct(
        Action\Context $context,
        protected readonly Management $management,
        protected readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    protected function validateFormKey(): void
    {
        if (!$this->_formKeyValidator->validate($this->getRequest())) {
            throw new LocalizedException(__('Your form session has expired. Refresh the page and try again.'));
        }
    }
}
