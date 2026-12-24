<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Faq;

use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_SeoSuite::faq_edit';

    public function __construct(Action\Context $context, private readonly PageFactory $pages)
    {
        parent::__construct($context);
    }

    public function execute(): Page
    {
        $page = $this->pages->create();
        $page->setActiveMenu(Index::ADMIN_RESOURCE);
        $page->getConfig()->getTitle()->prepend(__('Edit FAQ Record'));
        return $page;
    }
}
