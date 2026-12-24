<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Retired;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_SeoSuite::retired_edit';

    public function __construct(Action\Context $context, private readonly PageFactory $pages)
    {
        parent::__construct($context);
    }

    public function execute(): Page
    {
        $page = $this->pages->create();
        $page->setActiveMenu(Index::ADMIN_RESOURCE);
        $page->getConfig()->getTitle()->prepend(__('Edit retired URL'));
        return $page;
    }
}
