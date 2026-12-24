<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Url;

use KramKit\SeoSuite\Model\Link\StorePath;
use KramKit\SeoSuite\Model\Url\CatalogRoute;
use KramKit\SeoSuite\Model\Url\Settings;
use Magento\Framework\App\FrontController;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

final class Dispatch
{
    public function __construct(
        private readonly Settings $settings,
        private readonly StoreManagerInterface $stores,
        private readonly StorePath $paths,
        private readonly CatalogRoute $catalog,
        private readonly ResponseFactory $responses
    ) {
    }

    public function aroundDispatch(FrontController $subject, callable $proceed, RequestInterface $request): mixed
    {
        $result = null;
        if (
            $request instanceof Http && in_array($request->getMethod(), ['GET', 'HEAD'], true)
            && !$request->isAjax() && !str_starts_with($request->getRequestUri(), '//')
        ) {
            try {
                $result = $this->apply($request);
            } catch (LocalizedException) {
                // A missing store or attribute leaves the request with the native router.
            }
        }
        return $result ?? $proceed($request);
    }

    private function apply(Http $request): ?HttpInterface
    {
        $path = $request->getOriginalPathInfo();
        if (!$this->paths->isPublic($path) || $path === '/') {
            return null;
        }

        $store = $this->stores->getStore();
        $storeId = (int) $store->getId();
        $options = $this->settings->options($storeId);
        if ($options === null) {
            return null;
        }

        $codec = $options['codec'];
        $query = $request->getQueryValue();
        $baseUrl = $store->getBaseUrl();
        $rewrite = $this->catalog->lookup($path, $storeId);
        if ($rewrite !== null) {
            if (!$options['query'] || $options['reverse'] || $query === [] || !$this->catalog->isCategory($rewrite)) {
                return null;
            }

            $encoded = $codec->encode($path, $query, $options['filters'], $options['pager'], $this->catalog->validFilter(...));
            return ($encoded['path'] !== $path || $encoded['query'] !== $query)
                && ($encoded['path'] === $path || $this->catalog->lookup($encoded['path'], $storeId) === null)
                ? $this->redirect($baseUrl, $encoded['path'], $encoded['query'])
                : null;
        }

        foreach ($codec->decode($path) as $candidate) {
            if (
                !$this->catalog->isCategory($this->catalog->lookup($candidate['base'], $storeId))
                || !$this->validFilters($candidate['filters'])
            ) {
                continue;
            }

            $params = $candidate['filters'];
            if ($candidate['page'] !== null) {
                $params['p'] = $candidate['page'];
            }
            if (array_intersect_key($params, $query) !== []) {
                return null;
            }

            if ($options['reverse']) {
                return $this->redirect($baseUrl, $candidate['base'], $query + $params);
            }
            if (
                ($candidate['filters'] !== [] && !$options['filters'])
                || ($candidate['page'] !== null && !$options['pager'])
            ) {
                return null;
            }

            if ($options['query']) {
                $canonical = $codec->encode($candidate['base'], $params, $options['filters'], $options['pager'], $this->catalog->validFilter(...));
                if (
                    $canonical['path'] !== $path && ($canonical['path'] === $candidate['base']
                    || $this->catalog->lookup($canonical['path'], $storeId) === null)
                ) {
                    return $this->redirect($baseUrl, $canonical['path'], $query + $canonical['query']);
                }
            }

            $request->setPathInfo($candidate['base']);
            $request->setQueryValue($params);
            return null;
        }

        return null;
    }

    /** @param array<string, string> $filters */
    private function validFilters(array $filters): bool
    {
        foreach ($filters as $code => $value) {
            if (!$this->catalog->validFilter($code, $value)) {
                return false;
            }
        }
        return true;
    }

    /** @param array<string, mixed> $query */
    private function redirect(string $base, string $path, array $query): ?HttpInterface
    {
        $href = $this->paths->href($base, $path);
        if ($href === null) {
            return null;
        }

        $response = $this->responses->create();
        if (!$response instanceof HttpInterface) {
            return null;
        }

        $suffix = $query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $response->setRedirect($href . $suffix, 301);
        $response->setHeader('Cache-Control', 'no-store', true);
        $response->setBody('');
        return $response;
    }
}
