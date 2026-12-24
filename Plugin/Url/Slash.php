<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Url;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Link\StorePath;
use KramKit\SeoSuite\Model\Url\Address;
use KramKit\SeoSuite\Model\Url\CatalogRoute;
use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Framework\App\FrontController;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

final class Slash
{
    public function __construct(
        private readonly Config $config,
        private readonly Address $address,
        private readonly CatalogRoute $routes,
        private readonly GetPageByIdentifierInterface $pages,
        private readonly StoreManagerInterface $stores,
        private readonly StorePath $paths,
        private readonly ResponseFactory $responses
    ) {
    }

    public function aroundDispatch(FrontController $subject, callable $proceed, RequestInterface $request): mixed
    {
        if (!$request instanceof Http || !in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || in_array($this->config->value('address/slash'), ['', 'native'], true)
            || $request->isAjax() || !$this->config->enabled() || !$this->config->flag('address/redirect')) {
            return $proceed($request);
        }
        $path = $request->getPathInfo();
        if (!$this->paths->isPublic($path) || $path === '/' || str_starts_with($request->getRequestUri(), '//')) {
            return $proceed($request);
        }
        $store = $this->stores->getStore();
        $id = (int) $store->getId();
        $plain = rtrim($path, '/');
        $match = $this->routes->lookup($plain, $id);
        if ($match && ($match->getRedirectType() || !in_array($match->getEntityType(), ['product', 'category', 'cms-page'], true))) {
            return $proceed($request);
        }
        if (!$match) {
            try {
                $page = $this->pages->execute(ltrim($plain, '/'), $id);
                if (!$page->isActive()) {
                    return $proceed($request);
                }
            } catch (NoSuchEntityException) {
                return $proceed($request);
            }
        }
        $desired = $this->address->format($plain, $id);
        if ($desired !== $path) {
            $target = $this->paths->href($store->getBaseUrl(), $desired);
            if ($target !== null) {
                $query = http_build_query($request->getQueryValue(), '', '&', PHP_QUERY_RFC3986);
                return $this->responses->create()->setRedirect($target . ($query !== '' ? '?' . $query : ''), 301);
            }
        }
        if ($plain !== $path) {
            $request->setPathInfo($plain);
        }
        return $proceed($request);
    }
}
