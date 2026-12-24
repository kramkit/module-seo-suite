<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page;

use KramKit\SeoSuite\Model\Config;
use Magento\Catalog\Helper\Data as CatalogConfig;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as Attributes;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as Products;
use Magento\Eav\Model\Entity\Attribute\Source\Table;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;

/** Project only the raw catalog fields admitted by the product condition editor. */
final class ProductConditions
{
    private const PUBLIC_CODES = [
        'name', 'url_key', 'description', 'short_description', 'color', 'manufacturer',
    ];

    private ?array $profiles = null;
    private array $fields = [];

    public function __construct(
        private readonly Config $config,
        private readonly Attributes $attributes,
        private readonly Products $products,
        private readonly CatalogConfig $catalog
    ) {
    }

    public function options(): array
    {
        $options = array_values($this->profiles());
        usort($options, static fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));
        return $options;
    }

    /** Check new or edited rules against the current catalog attribute definitions. */
    public function validate(array $rules): void
    {
        foreach (array_values($rules) as $index => $rule) {
            foreach ($rule['conditions']['terms'] ?? [] as $term) {
                if ($term['field'] !== 'attribute') {
                    continue;
                }
                $code = $term['code'];
                $profile = $this->profiles()[$code] ?? null;
                if (
                    $profile === null
                    || !Conditions::validAttributeOperand($profile['input'], $term['op'], $term['value'])
                ) {
                    throw new LocalizedException(__(
                        'Check the attribute, comparison, and value for "%1" in SEO rule %2.',
                        $code,
                        $rule['_position'] ?? $index + 1
                    ));
                }
            }
        }
    }

    /** @return array{attributes: array<string, string>, price: bool} */
    public function fields(int $storeId, ?string $source = null): array
    {
        $source ??= $this->config->value('general/rules', $storeId);
        if (isset($this->fields[$source])) {
            return $this->fields[$source];
        }
        $fields = ['attributes' => [], 'price' => false];
        foreach (Rules::decode($source) as $rule) {
            if (($rule['type'] ?? null) !== 'product' || !Conditions::valid($rule['conditions'] ?? null, 'product')) {
                continue;
            }
            foreach ($rule['conditions']['terms'] as $term) {
                if ($term['field'] === 'price') {
                    $fields['price'] = true;
                } elseif ($term['field'] === 'attribute' && isset($this->profiles()[$term['code']])) {
                    $fields['attributes'][$term['code']] = $this->profiles()[$term['code']]['input'];
                }
            }
        }
        return $this->fields[$source] = $fields;
    }

    /** @param array<int, mixed>|null $prices Scoped EAV prices when reading a product collection. */
    public function context(DataObject $entity, array $fields, ?array $prices = null): array
    {
        $context = [];
        if ($fields['price']) {
            $raw = $prices === null ? $entity->getData('price') : ($prices[(int) $entity->getId()] ?? null);
            $context['price'] = is_bool($raw) ? null : $this->scalar($raw);
        }
        foreach ($fields['attributes'] as $code => $input) {
            $value = $this->scalar($entity->getData($code));
            if ($value !== null && $input === 'multiselect') {
                $value = array_map('trim', explode(',', $value));
                foreach ($value as $option) {
                    if (!Conditions::validAttributeOperand('multiselect', 'eq', $option)) {
                        continue 2;
                    }
                }
            } elseif ($value === null || !Conditions::validAttributeOperand($input, 'eq', $value)) {
                continue;
            }
            $context['attributes'][$code] = ['input' => $input, 'value' => $value];
        }
        return $context;
    }

    /** Batch-read price directly from its EAV field, independently of catalog price indexes. */
    public function prices(array $ids, int $storeId): array
    {
        if (!$ids) {
            return [];
        }
        $collection = $this->products->create()
            ->setStoreId($this->catalog->isPriceGlobal() ? Store::DEFAULT_STORE_ID : $storeId)
            ->addAttributeToSelect('price')
            ->addFieldToFilter('entity_id', ['in' => $ids]);
        $prices = [];
        foreach ($collection->getItems() as $item) {
            $prices[(int) $item->getId()] = $item->getData('price');
        }
        return $prices;
    }

    private function profiles(): array
    {
        if ($this->profiles !== null) {
            return $this->profiles;
        }
        $this->profiles = [];
        foreach ($this->attributes->create()->getItems() as $attribute) {
            $code = (string) $attribute->getAttributeCode();
            $publicCustom = $attribute->getIsUserDefined()
                && ($attribute->getIsVisibleOnFront() || $attribute->getIsFilterable()
                    || $attribute->getIsFilterableInSearch() || $attribute->getUsedInProductListing());
            if (!Conditions::publicCode($code) || (!in_array($code, self::PUBLIC_CODES, true) && !$publicCustom)) {
                continue;
            }

            $input = (string) $attribute->getFrontendInput();
            $source = (string) $attribute->getSourceModel();
            if (in_array($input, ['select', 'multiselect'], true) && $source !== '' && $source !== Table::class) {
                continue;
            }
            if ($input === 'text' && $attribute->getBackendType() === 'decimal') {
                $input = 'decimal';
            }
            $operators = Conditions::attributeOperators($input);
            if ($operators !== []) {
                $this->profiles[$code] = [
                    'code' => $code, 'label' => (string) ($attribute->getDefaultFrontendLabel() ?: $code),
                    'input' => $input, 'operators' => $operators,
                ];
            }
        }
        return $this->profiles;
    }

    private function scalar(mixed $value): ?string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : null;
    }
}
