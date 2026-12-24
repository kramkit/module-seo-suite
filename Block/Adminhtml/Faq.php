<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Controller\Adminhtml\Faq\Edit;
use KramKit\SeoSuite\Controller\Adminhtml\Faq\Translate;
use KramKit\SeoSuite\Model\Faq\Fields;
use KramKit\SeoSuite\Model\Faq\FormData;
use KramKit\SeoSuite\Model\Faq\Management;
use KramKit\SeoSuite\Model\Faq\Translation;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

class Faq extends Template
{
    public function __construct(
        Context $context,
        private readonly Management $management,
        private readonly StoreManagerInterface $stores,
        private readonly AuthorizationInterface $authorization,
        private readonly DataPersistorInterface $drafts,
        private readonly Translation $translation,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function kind(): string
    {
        return Management::kind($this->getRequest()->getParam('kind'));
    }

    public function canEdit(): bool
    {
        return $this->authorization->isAllowed(Edit::ADMIN_RESOURCE);
    }

    public function filters(): array
    {
        $request = $this->getRequest();
        $status = $request->getParam('status');
        $search = $request->getParam('q');
        $store = filter_var($request->getParam('store'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        return [
            'kind' => $this->kind(),
            'status' => is_string($status) ? $status : '',
            'q' => is_string($search) ? mb_substr(trim($search), 0, 100) : '',
            'store' => $store === false ? '' : $store,
            'group' => $this->positive($request->getParam('group'), 0),
            'p' => $this->positive($request->getParam('p'), 1),
        ];
    }

    public function listing(array $filters): array
    {
        return $this->management->listing(
            $filters['kind'],
            $filters['status'],
            $filters['store'] === '' ? null : $filters['store'],
            $filters['q'],
            $filters['group'],
            $filters['p']
        );
    }

    /** Recent active entries for the editor. The lookup links still cover the whole library. */
    public function suggestions(string $kind): array
    {
        $rows = $this->management->listing($kind, 'active', null, '', 0, 1)['rows'];
        $options = [];
        foreach ($rows as $row) {
            $options[(int) $row['entry_id']] = mb_strimwidth((string) $row['content'], 0, 96, '…', 'UTF-8');
        }
        return $options;
    }

    public function recordId(): ?int
    {
        try {
            return Fields::id($this->getRequest()->getParam('id'), true);
        } catch (LocalizedException) {
            return null;
        }
    }

    public function record(int $id): array|false
    {
        $scope = $this->filters()['store'];
        $record = $id === 0
            ? ['store_id' => isset($this->labels()[$scope]) ? (int) $scope : 0]
            : $this->management->find($this->kind(), $id);
        $values = FormData::recover($this->drafts, $this->kind(), $id);
        if ($record === false || $values === null) {
            return $record;
        }
        $fields = [
            'content' => 'content', 'store_id' => 'store_id', 'sort_order' => 'sort_order',
            'status' => 'status', 'items' => '_form_items', 'targets' => '_form_targets',
        ];
        foreach ($fields as $input => $field) {
            if (array_key_exists($input, $values)) {
                $record[$field] = $values[$input];
            }
        }
        if (array_key_exists('content', $values)) {
            $record['title'] = $values['content'];
        }
        foreach (['is_active', 'on_landing'] as $field) {
            if (array_key_exists($field, $values)) {
                $record[$field] = $values[$field] === '1';
            }
        }
        $record['translations'] = array_replace($record['translations'] ?? [], $values['localized']);
        $record['_failed_form'] = true;
        return $record;
    }

    public function translations(int $id, array $record): array
    {
        $values = $record['translations'] ?? [];
        if (!empty($record['_failed_form'])) {
            return $values;
        }
        $draft = $this->drafts->get(Translate::DRAFT_KEY);
        if (!is_array($draft) || $draft['id'] !== $id || $draft['kind'] !== $this->kind()) {
            return $values;
        }

        $this->drafts->clear(Translate::DRAFT_KEY);
        $storeId = $draft['store_id'];
        if (
            $draft['source'] === ($record['title'] ?? $record['content'] ?? null)
            && $draft['current'] === ($values[$storeId] ?? null)
        ) {
            $values[$storeId] = $draft['translated'];
        }

        return $values;
    }

    public function translationStores(array $record): array
    {
        $scope = (int) ($record['store_id'] ?? 0);
        return array_filter(
            $this->labels(),
            fn (int $id): bool => ($scope === 0 || $id === $scope) && $this->translation->enabled($id),
            ARRAY_FILTER_USE_KEY
        );
    }

    public function labels(): array
    {
        $labels = [0 => (string) __('All Store Views')];
        foreach ($this->stores->getStores() as $store) {
            $labels[(int) $store->getId()] = $store->getName() . ' [' . $store->getCode() . ']';
        }
        return $labels;
    }

    private function positive(mixed $value, int $fallback): int
    {
        $value = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
        return $value === false ? $fallback : $value;
    }
}
