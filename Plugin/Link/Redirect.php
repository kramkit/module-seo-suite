<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Link;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Link\EntityPaths;
use KramKit\SeoSuite\Model\Link\RuleParser;
use KramKit\SeoSuite\Model\Link\StorePath;
use Magento\Framework\App\FrontController;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;

final class Redirect
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly RuleParser $parser,
        private readonly StorePath $paths,
        private readonly ResponseFactory $responses,
        private readonly UrlFinderInterface $rewrites,
        private readonly EntityPaths $entities,
        private readonly ?\KramKit\SeoSuite\Observer\PreserveSource $retained = null
    ) {
    }

    public function aroundDispatch(FrontController $subject, callable $proceed, RequestInterface $request): mixed
    {
        $location = null;
        if (
            $request instanceof Http
            && in_array($request->getMethod(), ['GET', 'HEAD'], true)
            && !$request->isAjax()
            && !str_starts_with($request->getRequestUri(), '//')
        ) {
            $location = $this->findLocation($request);
        }

        if ($location === null) {
            return $proceed($request);
        }

        $response = $this->responses->create();
        if (!$response instanceof HttpInterface) {
            return $proceed($request);
        }

        $response->setRedirect($location['url'], $location['status']);
        $response->setHeader('Cache-Control', 'no-store', true);
        $response->setBody('');
        return $response;
    }

    /**
     * @return array{url: string, status: int}|null
     */
    private function findLocation(Http $request): ?array
    {
        try {
            $path = $request->getOriginalPathInfo() ?: '/';
            if (!$this->paths->isPublic($path)) {
                return null;
            }

            $store = $this->storeManager->getStore();
            $storeId = (int) $store->getId();
            if ($storeId <= 0 || !$this->config->enabled($storeId)
                || $this->config->value('links/redirects_enabled', $storeId) === '0'
            ) {
                return null;
            }

            $simple = $this->parser->parseRedirects($this->config->value('links/redirects', $storeId));
            $advanced = $this->parser->parseAdvancedRedirects($this->config->value('links/advanced_redirects', $storeId));
            if (!isset($simple[$path]) && $advanced === []) {
                return null;
            }

            $rule = $this->trace($path, $storeId, $simple, $advanced);
            if ($rule === null) {
                return null;
            }

            if (str_starts_with($rule['target'], 'external:')) {
                $url = substr($rule['target'], 9);
                return \KramKit\SeoSuite\Model\Link\External::allowed(
                    $url, $this->config->value('links/external_hosts', $storeId), $store->getBaseUrl()
                ) ? ['url' => $url, 'status' => $rule['status']] : null;
            }
            $href = $this->paths->href($store->getBaseUrl(), $rule['target']);
            return $href === null ? null : ['url' => $href, 'status' => $rule['status']];
        } catch (LocalizedException) {
            return null;
        }
    }

    /**
     * @param array<string, array{target: string, status: int}> $simple
     * @param list<array{source: string, target: string, status: int, priority: int, from: string, until: string, enabled: bool}> $advanced
     * @return array{target: string, status: int}|null
     */
    private function trace(string $path, int $storeId, array $simple, array $advanced): ?array
    {
        $today = gmdate('Y-m-d');
        $visited = [];
        $first = null;
        do {
            $key = rtrim(rawurldecode($path), '/');
            if (isset($visited[$key])) {
                return null;
            }
            $visited[$key] = true;

            $rewrite = $path === '/' ? null : $this->rewrites->findOneByData([
                'request_path' => substr($path, 1),
                'store_id' => $storeId,
            ]);
            if (
                $rewrite !== null && (int) $rewrite->getRedirectType() === 0
                && !$this->paths->isPublic('/' . (string) $rewrite->getTargetPath())
            ) {
                return null;
            }

            $rule = $this->advancedRule($path, $rewrite, $storeId, $today, $advanced) ?? $simple[$path] ?? null;
            if ($rule === null) {
                return $rewrite !== null && (int) $rewrite->getRedirectType() !== 0 ? null : $first;
            }

            if (str_starts_with($rule['target'], 'external:')) {
                return $first ?? $rule;
            }
            $target = $this->entities->resolve($rule['target'], $storeId);
            if ($target === null) {
                return null;
            }

            $path = $target['path'];
            $first ??= ['target' => $path, 'status' => $rule['status']];
        } while (count($visited) <= count($simple) + count($advanced));

        return null;
    }

    /**
     * @param list<array{source: string, target: string, status: int, priority: int, from: string, until: string, enabled: bool}> $rules
     * @return array{target: string, status: int}|null
     */
    private function advancedRule(string $path, ?UrlRewrite $rewrite, int $storeId, string $today, array $rules): ?array
    {
        $selector = null;
        $readSelector = false;
        foreach ($rules as $rule) {
            if (
                !$rule['enabled'] || ($rule['from'] !== '' && $today < $rule['from'])
                || ($rule['until'] !== '' && $today > $rule['until'])
            ) {
                continue;
            }

            if (!str_starts_with($rule['source'], '/') && !$readSelector) {
                $selector = $rewrite ? $this->entities->selector($rewrite, $storeId)
                    : $this->retained?->selector($path, $storeId);
                $readSelector = true;
            }
            if ($rule['source'] === $path || $rule['source'] === $selector) {
                return $rule;
            }
        }

        return null;
    }
}
