<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

class Router implements RouterInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly StoreManagerInterface $stores,
        private readonly ActionFactory $actions
    ) {
    }

    public function match(RequestInterface $request): ?ActionInterface
    {
        $path = $request->getPathInfo();
        $document = Document::tryFrom(substr($path, 1));
        if (
            $document === null || $path !== '/' . $document->value
            || !$this->settings->enabled((int) $this->stores->getStore()->getId(), $document)
        ) {
            return null;
        }

        $request->setAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS, $document->value);
        $request->setPathInfo('/kramkitseo/document/index');
        return $this->actions->create(Forward::class);
    }
}
