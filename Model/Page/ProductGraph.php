<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Markup\Offer;
use KramKit\SeoSuite\Model\Page\Markup\Options;
use KramKit\SeoSuite\Model\Page\Markup\Pictures;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Review\Model\ResourceModel\Review\CollectionFactory;
use Magento\Review\Model\Review;
use Magento\Review\Model\ReviewFactory;
use Magento\Store\Model\Store;

final class ProductGraph
{
    private const DIMENSIONS = ['color', 'size', 'material', 'pattern', 'ageGroup', 'gender'];
    private const MEASURES = ['weight', 'height', 'width', 'depth'];

    public function __construct(
        private readonly Config $config,
        private readonly EntityData $data,
        private readonly Options $options,
        private readonly Pictures $pictures,
        private readonly Offer $offers,
        private readonly ReviewFactory $reviews,
        private readonly CollectionFactory $collection,
        private readonly array $publicCatalog = []
    ) {
    }

    public function build(Product $product, Store $store, string $url, string $image, ?string $organization = null): array
    {
        $storeId = (int) $store->getId();
        $action = $this->publicAction($product, $store);
        if ($action === 'hide' || $action === 'price') {
            return [];
        }
        $profile = $this->options->get('product', $storeId);
        $mapping = ($profile['attributes'] ?? []) + Rules::decode($this->config->value('markup/attributes', $storeId), false);
        $image = $this->pictures->forEntity($product, $store, $profile['image'] ?? 'base', $image);
        $result = $this->item($product, $store, $url, $image, $mapping, $profile, $action === 'allow', $organization);

        if ($this->config->flag('markup/gallery', $storeId)) {
            $images = array_filter(array_unique([$image, ...$this->pictures->gallery($product)]));
            if ($images !== []) {
                $result['image'] = array_values($images);
            }
        }

        $identifiers = $this->config->flag('markup/identifiers', $storeId);
        $mode = $profile['category'] ?? ($identifiers ? 'deepest' : 'none');
        if ($mode !== 'none') {
            $category = $mode === 'first'
                ? $product->getCategoryCollection()->setStoreId($storeId)->addIsActiveFilter()
                    ->addFieldToFilter('path', ['like' => '1/' . (int) $store->getRootCategoryId() . '/%'])
                    ->addAttributeToSelect('name')->setOrder('entity_id', 'ASC')->setPageSize(1)->getFirstItem()
                : $this->data->category($product, $store);
            if ($category && $category->getId()
                && !($this->publicCatalog['policy'] ?? null)?->categoryHidden((int) $category->getId(), $storeId)
            ) {
                $result['category'] = Text::clean((string) $category->getName());
            }
        }
        if ($profile['related'] ?? $identifiers) {
            $result += $this->related($product, $store);
        }

        if ($this->config->flag('markup/reviews', $storeId)) {
            $result += $this->ratings($product, $storeId, $profile);
        }

        if ($action === 'allow' && $product->getTypeId() === Configurable::TYPE_CODE && $this->config->flag('markup/variants', $storeId)) {
            $result = $this->variants($result, $product, $store, $url, $image, $mapping, $profile, $organization);
        }
        return $result;
    }

    public function listing(
        Product $product,
        Store $store,
        string $url,
        string $imageMode,
        bool $includeOffers,
        ?string $organization = null
    ): array {
        $action = $this->publicAction($product, $store);
        if ($action === 'hide' || $action === 'price') {
            return [];
        }
        $image = $this->pictures->forEntity($product, $store, $imageMode);
        $profile = $this->options->get('product', (int) $store->getId());
        return $this->item($product, $store, $url, $image, [], $profile, $includeOffers && $action === 'allow', $organization);
    }

    private function publicAction(Product $product, Store $store): string
    {
        return ($this->publicCatalog['policy'] ?? null)?->action((int) $product->getId(), (int) $store->getId()) ?? 'allow';
    }

    private function variants(
        array $parent,
        Product $product,
        Store $store,
        string $url,
        string $image,
        array $mapping,
        array $profile,
        ?string $organization
    ): array {
        $type = $product->getTypeInstance();
        $axes = [];
        foreach ($type->getConfigurableAttributes($product) as $attribute) {
            $model = $attribute->getProductAttribute();
            if ($model && $model->getId()) {
                $axes[(int) $model->getId()] = $model;
            }
        }
        if ($axes === []) {
            return $parent;
        }

        $mapped = ($profile['variant_mapping'] ?? []) + $mapping;
        $variants = $dimensions = $offers = $seen = [];
        $truncated = false;
        foreach ($type->getUsedProducts($product) as $child) {
            $action = $this->publicAction($child, $store);
            if ((int) $child->getStatus() !== 1 || $action === 'hide' || $action === 'price') {
                continue;
            }

            $available = $this->offers->inStock($child, $store, $profile['availability_fallback'] ?? 'legacy');
            if ($available !== true && !($profile['include_unavailable'] ?? false)) {
                continue;
            }

            $selection = $properties = $extra = $childDimensions = [];
            foreach ($axes as $id => $attribute) {
                $code = $attribute->getAttributeCode();
                $value = $child->getData($code);
                if (!is_numeric($value) || (int) $value <= 0) {
                    continue 2;
                }

                $selection[$id] = (int) $value;
                $label = $attribute->getSource()->getOptionText($value);
                if (!is_scalar($label) || Text::clean((string) $label) === '') {
                    continue 2;
                }

                $key = array_search($code, $mapped, true) ?: $code;
                if (in_array($key, self::DIMENSIONS, true)) {
                    $properties[$key] = Text::clean((string) $label);
                    $childDimensions[$key] = (int) $value;
                } elseif (($profile['unmapped_attributes'] ?? 'additional_property') === 'additional_property') {
                    $extra[] = [
                        '@type' => 'PropertyValue', 'propertyID' => $code,
                        'name' => Text::clean((string) ($attribute->getStoreLabel() ?: $code)),
                        'value' => Text::clean((string) $label),
                    ];
                    $childDimensions[$code] = (int) $value;
                }
            }
            ksort($selection, SORT_NUMERIC);
            $fragment = http_build_query($selection, '', '&', PHP_QUERY_RFC3986);
            if (isset($seen[$fragment])) {
                continue;
            }
            $seen[$fragment] = true;

            if (count($variants) >= ($profile['variant_limit'] ?? 100)) {
                $truncated = true;
                break;
            }

            $childUrl = explode('#', $url, 2)[0] . '#' . $fragment;
            $item = $this->item(
                $child,
                $store,
                $childUrl,
                $this->pictures->forEntity($child, $store, $profile['image'] ?? 'base', $image),
                $mapping,
                $profile,
                $action === 'allow',
                $organization
            );
            if ($extra !== []) {
                $item['additionalProperty'] = array_merge($extra, $item['additionalProperty'] ?? []);
            }
            foreach ($childDimensions as $key => $value) {
                $dimensions[$key][$value] = true;
            }
            $variants[] = ['@id' => $childUrl] + $properties + $item;
            if (!empty($item['offers']) && $available === true) {
                $offers[] = $item['offers'];
            }
        }

        $mode = $profile['variant_mode'] ?? 'group';
        if ($mode !== 'group') {
            if ($truncated || count($offers) < 2) {
                return $parent;
            }
            $prices = array_column($offers, 'price');
            $parent['offers'] = $mode === 'multiple' ? $offers : [
                '@type' => 'AggregateOffer', 'url' => $url,
                'priceCurrency' => $offers[0]['priceCurrency'],
                'lowPrice' => min($prices), 'highPrice' => max($prices), 'offerCount' => count($offers),
            ];
            return $parent;
        }

        $vary = [];
        foreach ($dimensions as $key => $values) {
            if (count($values) > 1) {
                $vary[] = in_array($key, self::DIMENSIONS, true) ? Offer::SCHEMA . $key : $key;
            }
        }
        if (count($variants) >= 2 && $vary !== []) {
            $parent['@type'] = 'ProductGroup';
            $parent['productGroupID'] = (string) $product->getData('sku');
            $parent['variesBy'] = $vary;
            $parent['hasVariant'] = $variants;
        }
        return $parent;
    }

    private function item(
        Product $product,
        Store $store,
        string $url,
        string $image,
        array $mapping,
        array $profile,
        bool $includeOffer,
        ?string $organization
    ): array {
        $description = isset($profile['description_attribute'])
            ? $this->data->attribute($product, $profile['description_attribute']) : '';
        $description = $description !== '' ? $description
            : Text::clean((string) ($product->getShortDescription() ?: $product->getDescription()));
        $sku = isset($profile['sku_attribute']) ? $this->data->attribute($product, $profile['sku_attribute']) : '';
        $sku = $sku !== '' ? $sku : (string) $product->getData('sku');
        $result = self::filled([
            '@type' => 'Product', 'name' => Text::clean((string) $product->getName()),
            'sku' => ($profile['sku'] ?? true) ? $sku : '', 'url' => $url, 'image' => $image,
            'description' => $this->truncate($description, $profile['description_limit'] ?? 0),
            'itemCondition' => $this->offers->condition($product, $profile),
        ]);

        $units = Rules::decode($this->config->value('markup/measurement', (int) $store->getId()), false);
        foreach ($profile['measurements'] ?? [] as $property => $measurement) {
            $mapping[$property] = $measurement['attribute'];
            $units[$property] = $measurement['unit'];
        }
        if (isset($profile['weight_unit']) && !isset($mapping['weight'])) {
            $mapping['weight'] = 'weight';
        }
        foreach ($mapping as $property => $code) {
            if (!is_string($code) || !is_string($property) || preg_match('/\A[a-zA-Z][a-zA-Z0-9]{0,59}\z/D', $property) !== 1
                || !preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D', $code) || ($property === 'sku' && !($profile['sku'] ?? true))
                || in_array($property, ['offers', 'hasVariant', 'image', 'url', 'aggregateRating', 'review'], true)
            ) {
                continue;
            }

            $value = $this->data->attribute($product, $code);
            if ($value === '') {
                continue;
            }
            if (preg_match('/\Agtin(?:8|12|13|14)?\z/D', $property) === 1 && !$this->isGtin($value, $property)) {
                continue;
            }
            if (in_array($property, self::MEASURES, true)) {
                $unit = $units[$property] ?? ($property === 'weight' ? $profile['weight_unit'] ?? null : null);
                if (is_string($unit) && preg_match('/\A[a-zA-Z0-9]{1,12}\z/D', $unit) === 1
                    && is_numeric($value) && is_finite((float) $value) && (float) $value >= 0
                ) {
                    $result[$property] = ['@type' => 'QuantitativeValue', 'value' => (float) $value, 'unitCode' => $unit];
                }
                continue;
            }

            $result[$property] = match ($property) {
                'brand' => ['@type' => 'Brand', 'name' => $value],
                'manufacturer' => ['@type' => 'Organization', 'name' => $value],
                'description' => $this->truncate($value, $profile['description_limit'] ?? 0),
                'sameAs' => $this->urls($value),
                default => $value,
            };
        }

        foreach (['model_attribute' => 'model', 'identifier_attribute' => 'productID', 'same_as_attribute' => 'sameAs'] as $key => $property) {
            if (isset($profile[$key])) {
                $raw = $property === 'sameAs'
                    ? $this->availableRawAttribute($product, $profile[$key])
                    : $this->data->attribute($product, $profile[$key]);
                if ($raw !== '') {
                    $result[$property] = $property === 'sameAs' ? $this->urls($raw) : $raw;
                }
            }
        }

        foreach ($profile['properties'] ?? [] as $label => $code) {
            $value = $this->data->attribute($product, $code);
            $name = Text::clean((string) $label);
            if ($value !== '' && $name !== '') {
                $result['additionalProperty'][] = ['@type' => 'PropertyValue', 'name' => $name, 'value' => $value];
            }
        }

        if ($includeOffer) {
            $offer = $this->offers->build($product, $store, $url, $profile);
            if ($offer !== []) {
                if ($organization !== null) {
                    $offer['seller'] = ['@id' => $organization];
                }
                $result['offers'] = $offer;
            }
        }
        return self::filled($result);
    }

    private function related(Product $product, Store $store): array
    {
        $related = $product->getRelatedProductCollection()->setStoreId((int) $store->getId())
            ->addStoreFilter($store)->addAttributeToSelect('name')->addUrlRewrite()
            ->addAttributeToFilter('status', 1)->addAttributeToFilter('visibility', ['in' => [2, 3, 4]])->setPageSize(20);
        $result = [];
        foreach ($related as $item) {
            $url = (string) $item->getProductUrl();
            $name = Text::clean((string) $item->getName());
            if ($name !== '' && Rules::validUrl($url, true, false) && $this->publicAction($item, $store) !== 'hide') {
                $result['isRelatedTo'][] = ['@type' => 'Product', 'url' => $url, 'name' => $name];
            }
        }
        return $result;
    }

    private function ratings(Product $product, int $storeId, array $profile): array
    {
        $copy = clone $product;
        $this->reviews->create()->getEntitySummary($copy, $storeId);
        $summary = $copy->getRatingSummary();
        if (!$summary || (int) $summary->getReviewsCount() < 1 || (float) $summary->getRatingSummary() <= 0) {
            return [];
        }

        $scale = $profile['rating_scale'] ?? 5;
        $result = ['aggregateRating' => [
            '@type' => 'AggregateRating', 'ratingValue' => $this->score((float) $summary->getRatingSummary(), $scale),
            'reviewCount' => (int) $summary->getReviewsCount(), 'bestRating' => $scale,
        ]];
        $limit = $profile['review_limit'] ?? 5;
        if (!($profile['individual_reviews'] ?? true) || $limit === 0) {
            return $result;
        }

        $reviews = $this->collection->create()->addStoreFilter($storeId)
            ->addStatusFilter(Review::STATUS_APPROVED)->addEntityFilter('product', $product->getId())
            ->setDateOrder()->setPageSize($limit)->addRateVotes();
        foreach ($reviews as $review) {
            $scores = [];
            foreach ($review->getRatingVotes() as $vote) {
                if ((float) $vote->getPercent() > 0) {
                    $scores[] = (float) $vote->getPercent();
                }
            }
            $nickname = Text::clean((string) $review->getNickname());
            if ($scores !== [] && $nickname !== '') {
                $result['review'][] = self::filled([
                    '@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => $nickname],
                    'name' => Text::clean((string) $review->getTitle()),
                    'reviewBody' => Text::clean((string) $review->getDetail()),
                    'datePublished' => substr((string) $review->getCreatedAt(), 0, 10),
                    'reviewRating' => [
                        '@type' => 'Rating', 'bestRating' => $scale,
                        'ratingValue' => $this->score(array_sum($scores) / count($scores), $scale),
                    ],
                ]);
            }
        }
        return $result;
    }

    private function score(float $percent, int $scale): float
    {
        return round(max(1, min(100, $percent) * $scale / 100), 2);
    }

    private function availableRawAttribute(Product $product, string $code): string
    {
        $attribute = $product->getResource()->getAttribute($code);
        return $attribute && $attribute->getIsVisibleOnFront() ? (string) $product->getData($code) : '';
    }

    private function urls(string $value): array
    {
        $urls = preg_split('/[\r\n,]+/u', $value) ?: [];
        return array_values(array_unique(array_filter(array_map('trim', $urls),
            static fn (string $url): bool => Rules::validUrl($url, true, false)
        )));
    }

    private function isGtin(string $value, string $property): bool
    {
        $length = strlen($value);
        if (!ctype_digit($value) || !in_array($length, [8, 12, 13, 14], true)
            || ($property !== 'gtin' && $property !== 'gtin' . $length)
        ) {
            return false;
        }

        $sum = 0;
        for ($i = $length - 2, $weight = 3; $i >= 0; --$i, $weight = 4 - $weight) {
            $sum += ((int) $value[$i]) * $weight;
        }
        return (10 - $sum % 10) % 10 === (int) $value[$length - 1];
    }

    private function truncate(string $text, int $limit): string
    {
        return $limit > 0 ? rtrim(mb_substr($text, 0, $limit, 'UTF-8')) : $text;
    }

    private static function filled(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => $value !== '' && $value !== null && $value !== []);
    }
}
