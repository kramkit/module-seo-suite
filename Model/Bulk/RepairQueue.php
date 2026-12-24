<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;

final class RepairQueue
{
    private const PAGE_SIZE = 25;

    public function __construct(
        private readonly RepairStore $queue,
        private readonly Session $auth,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    private function owner(): int
    {
        $id = (int) $this->auth->getUser()?->getId();
        if (!$id || !$this->authorization->isAllowed('KramKit_SeoSuite::audit')) {
            throw new LocalizedException(__('The SEO template plan ID is invalid.'));
        }
        return $id;
    }

    public function create(Store $store, array $input): string
    {
        return $this->queue->create($this->owner(), $store, $input);
    }

    private function owned(string $key): ?array
    {
        $run = $this->queue->get($key);
        if ($run && $this->owner() !== $run['user_id']) {
            throw new LocalizedException(__('The SEO template plan ID is invalid.'));
        }
        return $run;
    }

    public function command(string $key, string $operation): bool
    {
        $run = $this->owned($key);
        if (!$run) {
            return false;
        }
        $this->queue->command(
            $run['user_id'],
            $key,
            $operation,
            $this->authorization->isAllowed('KramKit_SeoSuite::edit')
        );
        return true;
    }

    public function view(string $key, int $page = 1): ?array
    {
        $run = $this->owned($key);
        if (!$run) {
            return null;
        }
        $context = $run['context'];
        $plan = $context['header'];
        $plan['repair'] = $context['options'] + ['kept' => $context['kept'], 'skipped' => $context['skipped']];
        $pages = max(1, (int) ceil($run['items'] / self::PAGE_SIZE));
        $page = max(1, min($pages, $page));
        if (in_array($run['status'], ['preview', 'applied', 'restored'], true)) {
            $plan['rows'] = $this->queue->rows($key, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);
        }
        $plan['progress'] = $this->details($run) + ['page' => $page, 'pages' => $pages];
        return $plan;
    }

    public function progress(string $key): ?array
    {
        $run = $this->owned($key);
        return $run ? $this->details($run) : null;
    }

    private function details(array $run): array
    {
        $context = $run['context'];
        return [
            'label' => (string) ($context['phase'] === 'scanning'
                ? __('%1 visible pages scanned', $run['checked'])
                : __('Processed %1 of %2 pages', $run['checked'], $context['total'])),
            'counts' => (string) __('Planned %1 · Applied %2 · Restored %3', $run['items'], $run['applied'], $run['restored']),
            'status' => $run['status'], 'phase' => $context['phase'], 'checked' => $run['checked'],
            'total' => $context['total'], 'items' => $run['items'], 'applied' => $run['applied'],
            'restored' => $run['restored'], 'warning' => $context['warning'],
            'error' => (string) match ($context['error']) {
                '' => '',
                'conflict' => __('%1 changed on %2 #%3 after preview.', ...$context['arguments']),
                'cms' => __('CMS page #%1 changed role or store assignments after preview.', ...$context['arguments']),
                'missing' => __('The %1 #%2 is no longer eligible for this store view.', ...$context['arguments']),
                'stale' => __('The catalog or rules changed. Preview the duplicate fixes again.'),
                'denied' => __('You are not permitted to save SEO template changes.'),
                'scope' => __('The template plan belongs to a different store view or base URL.'),
                'disabled' => __('Saved template updates are disabled for this store view.'),
                'busy' => __('Another template update is running for this store view.'),
                default => __('Could not complete the template plan operation.'),
            },
        ];
    }

    public function export(string $key): ?array
    {
        $run = $this->owned($key);
        if (!$run) {
            return null;
        }
        if (!in_array($run['status'], ['preview', 'applied', 'restored'], true)) {
            throw RepairStore::changed();
        }
        $plan = $run['context']['header'];
        $plan['repair'] = $run['context']['options'];
        $plan['rows'] = $this->allRows($key, $run['items']);
        return $plan;
    }

    private function allRows(string $key, int $items): \Generator
    {
        for ($offset = 0; $offset < $items; $offset += 100) {
            $rows = $this->queue->rows($key, $offset, 100);
            if (count($rows) !== min(100, $items - $offset)) {
                throw RepairStore::changed();
            }
            yield from $rows;
        }
    }
}
