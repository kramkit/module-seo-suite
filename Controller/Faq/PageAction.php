<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Faq;

use KramKit\SeoSuite\Model\Faq\Questions;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;

abstract class PageAction implements HttpGetActionInterface
{
    public function __construct(
        protected readonly Questions $questions,
        protected readonly RequestInterface $request,
        protected readonly StoreManagerInterface $stores,
        private readonly PageFactory $pages,
        private readonly ForwardFactory $forwards
    ) {
    }

    protected function storeId(): int
    {
        return (int) $this->stores->getStore()->getId();
    }

    protected function page(string $title): Page
    {
        $page = $this->pages->create();
        $page->getConfig()->getTitle()->set($title);
        return $page;
    }

    protected function missing(): Forward
    {
        return $this->forwards->create()->forward('noroute');
    }
}
