<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Faq;

use KramKit\SeoSuite\Model\Faq\Participation;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

abstract class PostAction implements HttpPostActionInterface
{
    public function __construct(
        protected readonly RequestInterface $request,
        protected readonly Participation $participation,
        protected readonly StoreManagerInterface $stores,
        protected readonly RedirectFactory $redirects,
        protected readonly ManagerInterface $messages,
        protected readonly LoggerInterface $logger,
        private readonly Validator $validator
    ) {
    }

    protected function validateFormKey(): void
    {
        if (!$this->validator->validate($this->request)) {
            throw new LocalizedException(__('Your form session has expired. Refresh the page and try again.'));
        }
    }
}
