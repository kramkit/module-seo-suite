<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Link;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Landing\Ownership;
use KramKit\SeoSuite\Model\Page\Composer;
use Magento\Cms\Model\Page;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

final class Crosslinks
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly Http $request,
        private readonly RuleParser $parser,
        private readonly StorePath $paths,
        private readonly EntityPaths $entityPaths,
        private readonly HtmlLinker $linker,
        private readonly Composer $composer,
        private readonly Ownership $landingPages
    ) {
    }

    public function apply(string $html, string $scope, ?Page $page = null, bool $landingCandidate = false): string
    {
        if ($html === '') {
            return $html;
        }

        try {
            $store = $this->storeManager->getStore();
            $storeId = (int) $store->getId();
            if ($storeId <= 0 || !$this->config->enabled($storeId)
                || $this->config->value('links/crosslinks_enabled', $storeId) === '0'
            ) {
                return $html;
            }

            $path = $this->request->getOriginalPathInfo() ?: '/';
            if (!$this->paths->isPublic($path)) {
                return $html;
            }

            $nativeScope = $scope;
            if (($page !== null || $landingCandidate) && $this->isLanding($path, $storeId, $page)) {
                $scope = 'landing:content';
            }
            $limit = $this->limit($scope, $storeId);
            if ($limit === 0) {
                return $html;
            }

            $base = $store->getBaseUrl();
            $rules = $this->advancedRules($scope, $nativeScope, $path, $storeId, $base);
            if (!$this->isCustomProductAttribute($scope) && $this->config->value('links/default_status', $storeId) !== '0') {
                $rules = array_merge($rules, $this->simpleRules($path, $storeId, $base));
            }

            usort($rules, static fn (array $a, array $b): int =>
                ($b['priority'] <=> $a['priority']) ?: (strlen($b['phrase']) <=> strlen($a['phrase'])));
            return $this->linker->link($html, $rules, $limit);
        } catch (LocalizedException) {
            return $html;
        }
    }

    private function isLanding(string $path, int $storeId, ?Page $page): bool
    {
        if ($page !== null && $this->landingPages->identify($page, $storeId) !== null) {
            return true;
        }

        try {
            return $this->composer->pathType($path, $storeId) !== null;
        } catch (LocalizedException) {
            return false;
        }
    }

    private function limit(string $scope, int $storeId): int
    {
        $default = $this->config->value('links/limit', $storeId);
        if (!ctype_digit($default) || (int) $default <= 0 || (int) $default > 50) {
            return 0;
        }

        $field = match (true) {
            str_starts_with($scope, 'product:') => 'limit_product',
            $scope === 'category:description' => 'limit_category',
            $scope === 'cms:page' => 'limit_cms_page',
            $scope === 'cms:block' => 'limit_cms_block',
            $scope === 'landing:content' => 'limit_landing',
            default => null,
        };
        $value = $field === null ? '' : $this->config->value('links/' . $field, $storeId);
        return $value === '' ? (int) $default : $this->bounded($value, 50, 0);
    }

    /** @return list<array{phrase: string, href: string, max: int, title: string, target: string, rel: string, priority: int}> */
    private function simpleRules(string $path, int $storeId, string $base): array
    {
        $quota = $this->bounded($this->config->value('links/default_quota', $storeId), 50, 1);
        if ($quota === 0) {
            return [];
        }

        $priority = $this->bounded($this->config->value('links/default_priority', $storeId), 100, 50);
        $targetWindow = $this->config->value('links/default_target', $storeId);
        $targetWindow = in_array($targetWindow, RuleParser::WINDOWS, true) ? $targetWindow : '';
        $relation = RuleParser::linkRelations($this->config->value('links/default_rel', $storeId), $targetWindow);
        $rules = [];
        foreach ($this->parser->parseKeywords($this->config->value('links/keywords', $storeId)) as $phrase => $target) {
            $href = $this->paths->href($base, $target);
            if ($href !== null && !$this->isSamePath($target, $path)) {
                $rules[] = [
                    'phrase' => (string) $phrase,
                    'href' => $href,
                    'max' => $quota,
                    'title' => '',
                    'target' => $targetWindow,
                    'rel' => $relation,
                    'priority' => $priority,
                ];
            }
        }
        return $rules;
    }

    private function bounded(string $value, int $max, int $default): int
    {
        return ctype_digit($value) && (int) $value <= $max ? (int) $value : $default;
    }

    public function isExcluded(mixed $flags): bool
    {
        $flags = is_array($flags) ? $flags : explode(',', (string) $flags);
        return in_array('links', array_map('trim', $flags), true);
    }

    /** @return list<array{phrase: string, href: string, max: int, title: string, target: string, rel: string, priority: int}> */
    private function advancedRules(string $scope, string $nativeScope, string $path, int $storeId, string $base): array
    {
        $rules = [];
        $targets = [];
        foreach ($this->parser->parseAdvancedKeywords($this->config->value('links/advanced_keywords', $storeId)) as $rule) {
            if (
                $rule['max'] === 0 || (!$this->appliesTo($rule['scopes'], $scope) && !$this->appliesTo($rule['scopes'], $nativeScope))
                || in_array($path, $rule['exclusions'], true)
            ) {
                continue;
            }

            $selector = $rule['target'];
            if (!array_key_exists($selector, $targets)) {
                if (str_starts_with($selector, 'external:')) {
                    $url = substr($selector, 9);
                    $targets[$selector] = External::allowed($url, $this->config->value('links/external_hosts', $storeId), $base)
                        ? ['path' => $url, 'name' => (string) parse_url($url, PHP_URL_HOST), 'external' => true] : null;
                } else {
                    $targets[$selector] = $this->entityPaths->resolve($selector, $storeId);
                }
            }
            $entity = $targets[$selector];
            if ($entity === null || $this->isSamePath($entity['path'], $path)) {
                continue;
            }

            $href = !empty($entity['external']) ? $entity['path'] : $this->paths->href($base, $entity['path']);
            if ($href !== null) {
                $rules[] = [
                    'phrase' => $rule['phrase'],
                    'href' => $href,
                    'max' => $rule['max'],
                    'title' => $rule['title'] === '@name' ? $entity['name'] : $rule['title'],
                    'target' => $rule['window'],
                    'rel' => $rule['rel'],
                    'priority' => $rule['priority'],
                    'expand' => true,
                ];
            }
        }
        return $rules;
    }

    /** @param list<string> $scopes */
    private function appliesTo(array $scopes, string $scope): bool
    {
        return in_array($scope, $scopes, true)
            || (!$this->isCustomProductAttribute($scope)
                && ($scopes === [] || (str_starts_with($scope, 'product:') && in_array('product:*', $scopes, true))));
    }

    private function isCustomProductAttribute(string $scope): bool
    {
        return str_starts_with($scope, 'product:')
            && !in_array($scope, ['product:description', 'product:short_description'], true);
    }

    private function isSamePath(string $left, string $right): bool
    {
        return rtrim(rawurldecode($left), '/') === rtrim(rawurldecode($right), '/');
    }
}
