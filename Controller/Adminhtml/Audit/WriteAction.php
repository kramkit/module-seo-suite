<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Audit;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;

abstract class WriteAction extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_SeoSuite::edit';

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento authorization hook.
    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed(Index::ADMIN_RESOURCE);
    }

    protected function validateFormKey(): void
    {
        if (!$this->_formKeyValidator->validate($this->getRequest())) {
            throw new LocalizedException(__('Your form session has expired. Refresh the page and try again.'));
        }
    }
}
