<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Faq;

use KramKit\SeoSuite\Controller\Adminhtml\Faq\Edit;
use KramKit\SeoSuite\Model\Faq\Fields;
use KramKit\SeoSuite\Model\Faq\Placement;
use KramKit\SeoSuite\Model\Faq\Settings;
use Magento\Catalog\Model\Category\DataProvider as CategoryForm;
use Magento\Catalog\Ui\DataProvider\Product\Form\ProductDataProvider as ProductForm;
use Magento\Cms\Model\Page\DataProvider as CmsForm;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;

class EntityForm
{
    public function __construct(
        private readonly Placement $placement,
        private readonly Settings $settings,
        private readonly AuthorizationInterface $authorization,
        private readonly RequestInterface $request
    ) {
    }

    public function afterGetMeta(object $subject, array $meta): array
    {
        if (!$this->authorization->isAllowed(Edit::ADMIN_RESOURCE)) {
            return $meta;
        }
        $type = $this->type($subject);
        $store = $this->store($type);
        if (!$this->settings->inlineEnabled($type, $store)) {
            return $meta;
        }
        $root = $type === 'product' ? 'data.product' : '';
        $children = [
            Placement::GROUPS_FIELD => $this->field([
                'formElement' => 'multiselect', 'dataType' => 'text', 'label' => __('Question collections'),
                'notice' => $store > 0
                    ? __('Leave empty to inherit the default FAQ block assignments.')
                    : __('Selected blocks appear on this page when enabled for the storefront store view.'),
                'dataScope' => Placement::GROUPS_FIELD, 'options' => $this->placement->options($store),
                'sortOrder' => 10, 'default' => [],
            ]),
            Placement::APPLY_FIELD => $this->field([
                'formElement' => 'input', 'dataType' => 'text', 'dataScope' => Placement::APPLY_FIELD,
                'visible' => false, 'sortOrder' => 20, 'default' => '1',
            ]),
        ];

        $meta['kramkit_faq'] = [
            'arguments' => ['data' => ['config' => [
                'componentType' => 'fieldset', 'collapsible' => true, 'sortOrder' => 135,
                'label' => __('Shopper help and answers'), 'dataScope' => $root,
            ]]],
            'children' => $children,
        ];
        return $meta;
    }

    public function afterGetData(object $subject, array $data): array
    {
        if (!$this->authorization->isAllowed(Edit::ADMIN_RESOURCE)) {
            return $data;
        }
        $type = $this->type($subject);
        $store = $this->store($type);
        if (!$this->settings->inlineEnabled($type, $store)) {
            return $data;
        }

        foreach ($data as $id => &$row) {
            if (!is_array($row)) {
                continue;
            }
            if ($type === 'product') {
                $row['product'] ??= [];
                $this->setFields($row['product'], $type, (int) $id, $store);
            } else {
                $this->setFields($row, $type, (int) $id, $store);
            }
        }
        unset($row);
        return $data;
    }

    private function field(array $config): array
    {
        return ['arguments' => ['data' => ['config' => ['componentType' => 'field'] + $config]]];
    }

    private function setFields(array &$row, string $type, int $id, int $store): void
    {
        $row[Placement::GROUPS_FIELD] ??= $this->placement->assignments($type, $id, $store);
        $row[Placement::APPLY_FIELD] = '1';
    }

    private function type(object $subject): string
    {
        return match (true) {
            $subject instanceof ProductForm => 'product',
            $subject instanceof CategoryForm => 'category',
            $subject instanceof CmsForm => 'cms',
        };
    }

    private function store(string $type): int
    {
        if ($type === 'cms') {
            return 0;
        }
        try {
            return Fields::id($this->request->getParam('store'), true);
        } catch (LocalizedException) {
            return 0;
        }
    }
}
