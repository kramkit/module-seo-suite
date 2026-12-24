<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page;

use KramKit\SeoSuite\Model\Config;

final class Composer
{
    private ?string $ruleSource = null;
    private array $storeRules = [];

    public function __construct(
        private readonly Config $config,
        private readonly Rules $rules,
        private readonly Text $text
    ) {
    }

    /** Resolve each output separately so a narrower rule need not repeat all common settings. */
    public function resolve(array $context, array $data, array $original, int $storeId, bool $scheduled = false): array
    {
        return $this->compose($context, $data, $original, $storeId, $scheduled, $this->storeRules($storeId));
    }

    /** Evaluate an unsaved list without replacing the cached store rules. */
    public function explain(array $context, array $data, array $original, int $storeId, array $rules): array
    {
        $trace = ['claims' => [], 'blocked' => []];
        $output = $this->compose($context, $data, $original, $storeId, false, $rules, $trace);
        return ['output' => $output] + $trace;
    }

    private function compose(
        array $context,
        array $data,
        array $original,
        int $storeId,
        bool $scheduled,
        array $rules,
        ?array &$trace = null
    ): array {
        $output = [];
        $handled = [];
        $type = $context['type'];
        if ($type === 'filtered') {
            $rules = $this->filterRules(
                $rules,
                $context,
                $this->config->value('indexing/filter_match', $storeId),
                $storeId
            );
        }
        if (!$scheduled && $type !== 'search') {
            $fallback = ['mode' => $this->config->flag('general/overwrite', $storeId) ? 'replace' : 'missing'];
            foreach (['title', 'description', 'keywords', 'h1'] as $key) {
                $fallback[$key] = $this->config->value($type . '/' . $key, $storeId);
            }
            $rules[] = $fallback;
        }
        foreach ($rules as $rule) {
            if (($scheduled && empty($rule['cron'])) || !$this->rules->matches($rule, $context, $storeId)) {
                continue;
            }
            if ($trace !== null && isset($rule['_position'])) {
                foreach (['title', 'description', 'keywords', 'h1', 'canonical', 'robots', 'product_schema', 'cms_block'] as $field) {
                    if (isset($rule[$field]) && $rule[$field] !== '') {
                        $trace['claims'][$field][] = $rule['_position'];
                    }
                }
            }
            foreach (['robots', 'canonical', 'product_schema', ...($scheduled ? [] : ['cms_block'])] as $key) {
                if (isset($rule[$key]) && $rule[$key] !== '') {
                    $output[$key] ??= $rule[$key];
                }
            }
            foreach (Rules::FIELDS as $key) {
                if (!isset($rule[$key]) || $rule[$key] === '' || isset($handled[$key])) {
                    continue;
                }
                $handled[$key] = true;
                if (($rule['mode'] ?? 'replace') === 'missing' && trim((string) ($original[$key] ?? '')) !== '') {
                    if ($trace !== null && isset($rule['_position'])) {
                        $trace['blocked'][$key] = 'filled';
                    }
                    continue;
                }
                $limit = in_array($key, ['title', 'description'], true)
                    ? (int) $this->config->value('general/' . $key . '_limit', $storeId) : 0;
                $value = $this->text->render($rule[$key], $data, $limit);
                if ($value !== '') {
                    $output[$key] = $value;
                } elseif ($trace !== null && isset($rule['_position'])) {
                    $trace['blocked'][$key] = 'empty';
                }
            }
        }
        return $output;
    }

    /** Resolve full combinations first, then an optional single matching facet in navigation order. */
    private function filterRules(array $rules, array $context, string $mode, int $storeId): array
    {
        $filters = $context['filters'] ?? [];
        $specific = $general = $single = [];
        foreach ($rules as $rule) {
            if (!isset($rule['filters'])) {
                $general[] = $rule;
                continue;
            }
            if ($this->rules->matches($rule, $context, $storeId)) {
                $specific[] = $rule;
                continue;
            }
            if (count($filters) < 2 || !in_array($mode, ['first', 'last'], true) || count($rule['filters']) !== 1) {
                continue;
            }
            $code = array_key_first($rule['filters']);
            if (!isset($filters[$code])) {
                continue;
            }
            $test = $context;
            $test['filters'] = [$code => $filters[$code]];
            if ($this->rules->matches($rule, $test, $storeId)) {
                $single[$code][] = $rule;
            }
        }
        if (!$specific && $single) {
            $order = array_keys($filters);
            foreach ($mode === 'last' ? array_reverse($order) : $order as $code) {
                if (isset($single[$code])) {
                    $specific = $single[$code];
                    foreach ($specific as &$rule) {
                        foreach ($filters as $key => $value) {
                            $rule['filters'][$key] ??= '*';
                        }
                    }
                    unset($rule);
                    break;
                }
            }
        }
        $rank = static fn(array $rule) => [
            $rule['priority'] ?? 0,
            count(array_filter($rule['filters'] ?? [], static fn($option) => $option !== '*')),
            count($rule['filters'] ?? [])
        ];
        $ordered = array_merge($specific, $general);
        usort($ordered, static fn($a, $b) => $rank($b) <=> $rank($a));
        return $ordered;
    }

    public function pathType(string $path, int $storeId): ?string
    {
        foreach ($this->storeRules($storeId) as $rule) {
            if (in_array($rule['type'] ?? '', Rules::PATH_TYPES, true)
                && $this->rules->matches($rule, ['path' => $path, 'type' => $rule['type']], $storeId)
            ) {
                return $rule['type'];
            }
        }
        return null;
    }

    /**
     * @param list<array{file: string, label: string, position: int, roles: list<string>}> $images
     * @return array<string, string>
     */
    public function galleryLabels(
        array $ctx,
        array $data,
        array $images,
        int $storeId,
        ?string $fallbackAlt = null,
        bool $scheduled = false
    ): array {
        if (($ctx['type'] ?? '') !== 'product' || $images === []) {
            return [];
        }

        $gallery = null;
        foreach ($this->storeRules($storeId) as $rule) {
            if (isset($rule['gallery']) && (!$scheduled || !empty($rule['cron'])) && $this->rules->matches($rule, $ctx, $storeId)) {
                $gallery = $rule;
                break;
            }
        }

        $labels = [];
        foreach ($images as $image) {
            if ($image['file'] === '' || isset($labels[$image['file']])) {
                continue;
            }
            $roles = $image['roles'];
            $base = in_array('image', $roles, true);
            $label = '';
            if ($gallery !== null) {
                if (($gallery['mode'] ?? 'replace') === 'missing' && trim($image['label']) !== '') {
                    continue;
                }
                $label = $this->text->render($gallery['gallery'], [
                    'image.position' => $image['position'],
                    'image.role' => $base ? 'image' : ($roles[0] ?? ''),
                    'image.roles' => implode(', ', $roles),
                    'image.label' => $image['label'],
                    'image.file' => $image['file'],
                ] + $data, 0, true);
            }
            if ($label === '' && $base && $fallbackAlt !== null) {
                $label = $fallbackAlt;
            }
            if ($label !== '') {
                $labels[$image['file']] = $label;
            }
        }
        return $labels;
    }

    private function storeRules(int $storeId): array
    {
        $raw = $this->config->value('general/rules', $storeId);
        if ($raw !== $this->ruleSource) {
            $this->storeRules = $this->rules->parse($raw);
            $this->ruleSource = $raw;
        }
        return $this->storeRules;
    }
}
