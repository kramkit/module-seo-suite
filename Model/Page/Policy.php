<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Url\Address;
use KramKit\SeoSuite\Model\Source\Robots;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/** Match the same store-specific directives for XML and incoming language links. */
final class Policy
{
    private array $parsed = [];

    public function __construct(
        private readonly Config $config,
        private readonly Rules $rules,
        private readonly ScopeConfigInterface $scope
    ) {
    }

    public function eligible(
        array $ctx,
        string $url,
        string $base,
        int $storeId,
        string $robots,
        string $canonical
    ): bool {
        if ($ctx['type'] === 'extra') {
            $ctx['type'] = 'landing';
        }
        $robots = in_array($robots, Robots::VALUES, true) ? $robots : '';
        $canonical = Rules::validUrl($canonical, true, true) ? $canonical : '';
        $raw = $this->config->value('general/rules', $storeId);
        $rules = $this->parsed[$raw] ??= $this->rules->parse($raw);
        foreach ($rules as $rule) {
            if ((!isset($rule['robots']) && !isset($rule['canonical'])) || !$this->rules->matches($rule, $ctx, $storeId)) {
                continue;
            }
            $robots = $robots ?: ($rule['robots'] ?? '');
            $canonical = $canonical ?: ($rule['canonical'] ?? '');
        }
        if ($robots === '') {
            $actions = Rules::decode($this->config->value('indexing/action_robots', $storeId), false);
            $robots = $this->pattern($ctx['path'], $storeId) ?: ($actions[Indexing::action($ctx['type'])] ?? '');
        }
        if ($robots === '') {
            $robots = (string) $this->scope->getValue(
                'design/search_engine_robots/default_robots',
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
        }
        if (str_starts_with($canonical, '/')) {
            $canonical = rtrim($base, '/') . $canonical;
        }
        return !str_contains(strtoupper($robots), 'NOINDEX') && ($canonical === ''
            || Address::normalize($canonical, $base, $this->config, $storeId)
                === Address::normalize($url, $base, $this->config, $storeId));
    }

    public function pattern(string $path, ?int $storeId = null): string
    {
        foreach (Rules::decode($this->config->value('indexing/patterns', $storeId), false) as $mask => $value) {
            if (is_string($mask) && fnmatch($mask, $path) && in_array($value, Robots::VALUES, true)) {
                return $value;
            }
        }
        return '';
    }
}
