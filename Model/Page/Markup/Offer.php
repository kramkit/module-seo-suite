<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page\Markup;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Rules;
use Magento\Catalog\Model\Product;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\IsProductSalableInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Store\Model\Store;

final class Offer
{
    public const SCHEMA = 'https://schema.org/';

    public function __construct(
        private readonly Config $config,
        private readonly Options $options,
        private readonly TimezoneInterface $clock,
        private readonly StockResolverInterface $stock,
        private readonly IsProductSalableInterface $salable
    ) {
    }

    public function build(Product $product, Store $store, string $url, array $profile): array
    {
        if (!in_array($product->getTypeId(), ['simple', 'virtual', 'downloadable'], true)
            || $product->getCanShowPrice() === false
        ) {
            return [];
        }

        $currency = (string) $store->getCurrentCurrencyCode();
        $price = $product->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
        if (!is_numeric($price) || !is_finite((float) $price) || (float) $price < 0
            || preg_match('/\A[A-Z]{3}\z/D', $currency) !== 1
        ) {
            return [];
        }

        $availability = $this->inStock($product, $store, $profile['availability_fallback'] ?? 'legacy');
        $offer = ['@type' => 'Offer', 'url' => $url, 'priceCurrency' => $currency, 'price' => $price + 0];
        if ($availability !== null) {
            $offer['availability'] = self::SCHEMA . ($availability ? 'InStock' : 'OutOfStock');
        }

        $condition = $this->condition($product, $profile);
        if ($condition !== null) {
            $offer['itemCondition'] = $condition;
        }

        $storeId = (int) $store->getId();
        foreach (['price_from' => 'validFrom', 'price_until' => 'priceValidUntil'] as $key => $property) {
            if (isset($profile[$key])) {
                $offer[$property] = $profile[$key];
            }
        }
        if ($this->config->flag('markup/price_expiry', $storeId) && $product->getSpecialToDate()
            && $product->getSpecialPrice() !== null
            && $this->clock->isScopeDateInInterval($store, $product->getSpecialFromDate(), $product->getSpecialToDate())
        ) {
            $special = $product->getPriceInfo()->getPrice('special_price');
            if ((float) $special->getValue() > 0 && abs((float) $special->getAmount()->getValue() - (float) $price) < 0.00001) {
                $offer['priceValidUntil'] = substr((string) $product->getSpecialToDate(), 0, 10);
                if ($product->getSpecialFromDate()) {
                    $offer['validFrom'] = substr((string) $product->getSpecialFromDate(), 0, 10);
                }
            }
        }
        if (isset($offer['validFrom'], $offer['priceValidUntil']) && $offer['validFrom'] > $offer['priceValidUntil']) {
            unset($offer['validFrom']);
        }

        $shipping = $this->options->get('shipping', $storeId);
        $returns = $this->options->get('returns', $storeId);
        $shippingDetails = $shipping !== [] ? $this->shipping($product, $shipping, $currency) : [];
        $returnPolicy = $returns !== [] ? $this->returns($product, $returns, $currency) : [];
        foreach ([
            'shipping' => ['shippingDetails', 'OfferShippingDetails', $shipping, $shippingDetails],
            'returns' => ['hasMerchantReturnPolicy', 'MerchantReturnPolicy', $returns, $returnPolicy],
        ] as $key => [$property, $type, $advanced, $details]) {
            if ($advanced === []) {
                $legacy = Rules::decode($this->config->value('markup/' . $key, $storeId), false);
                $details = $legacy !== [] ? ['@type' => $type] + $legacy : [];
            }
            if ($details !== []) {
                $offer[$property] = $details;
            }
        }

        return $offer;
    }

    public function inStock(Product $product, Store $store, string $fallback): ?bool
    {
        try {
            $website = $store->getWebsite();
            $stockId = $this->stock->execute(SalesChannelInterface::TYPE_WEBSITE, (string) $website->getCode())->getStockId();
            return $this->salable->execute((string) $product->getData('sku'), $stockId);
        } catch (\Exception) {
            if ($fallback !== 'legacy') {
                return $fallback === 'out_of_stock' ? false : null;
            }

            try {
                return (bool) $product->isSalable();
            } catch (\Exception) {
                return null;
            }
        }
    }

    public function condition(Product $product, array $profile): ?string
    {
        $raw = isset($profile['condition_attribute']) ? $this->publicAttribute($product, $profile['condition_attribute']) : null;
        $condition = is_scalar($raw) ? ($profile['condition_map'][(string) $raw] ?? null) : null;
        $condition ??= $profile['condition_default'] ?? '';
        return match ($condition) {
            'new' => self::SCHEMA . 'NewCondition',
            'used' => self::SCHEMA . 'UsedCondition',
            'damaged' => self::SCHEMA . 'DamagedCondition',
            'refurbished' => self::SCHEMA . 'RefurbishedCondition',
            default => null,
        };
    }

    private function shipping(Product $product, array $profile, string $currency): array
    {
        if (!($profile['enabled'] ?? false) || $product->getTypeId() !== 'simple') {
            return [];
        }
        $free = ($profile['free'] ?? false) || (isset($profile['free_attribute'])
            && in_array($this->publicAttribute($product, $profile['free_attribute']), [1, '1', true], true));
        if (!$free && !isset($profile['cost'])) {
            return [];
        }

        $delivery = [];
        foreach (['handling' => 'handlingTime', 'transit' => 'transitTime'] as $key => $property) {
            if (isset($profile[$key . '_min'], $profile[$key . '_max'])) {
                $delivery[$property] = [
                    '@type' => 'QuantitativeValue', 'unitCode' => 'DAY',
                    'minValue' => $profile[$key . '_min'], 'maxValue' => $profile[$key . '_max'],
                ];
            }
        }
        if (!empty($profile['business_days'])) {
            $delivery['businessDays'] = [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => array_map(static fn (string $day): string => self::SCHEMA . $day, $profile['business_days']),
            ];
        }
        if (isset($profile['cutoff'])) {
            $delivery['cutoffTime'] = $profile['cutoff'];
        }

        $price = ['@type' => 'MonetaryAmount', 'currency' => $currency];
        $price += $free || !isset($profile['max_cost'])
            ? ['value' => $free ? 0 : $profile['cost']]
            : ['minValue' => $profile['cost'], 'maxValue' => $profile['max_cost']];
        $result = [];
        foreach ($profile['countries'] as $country) {
            $details = [
                '@type' => 'OfferShippingDetails',
                'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => $country],
                'shippingRate' => $price,
            ];
            if ($delivery !== []) {
                $details['deliveryTime'] = ['@type' => 'ShippingDeliveryTime'] + $delivery;
            }
            $result[] = $details;
        }
        return count($result) === 1 ? $result[0] : $result;
    }

    private function returns(Product $product, array $profile, string $currency): array
    {
        if (!($profile['enabled'] ?? false)) {
            return [];
        }
        if (($profile['source'] ?? '') === 'attribute') {
            $attribute = $this->publicAttribute($product, $profile['attribute']);
            try {
                $raw = is_string($attribute) ? $attribute : '';
                if ($raw === '') {
                    return [];
                }
                $profile = Options::parse('returns', $raw);
            } catch (\InvalidArgumentException) {
                return [];
            }
        }

        $policy = match ($profile['policy'] ?? '') {
            'finite' => 'MerchantReturnFiniteReturnWindow',
            'unlimited' => 'MerchantReturnUnlimitedWindow',
            'not_permitted' => 'MerchantReturnNotPermitted',
            default => null,
        };
        if ($policy === null || empty($profile['countries'])
            || ($policy === 'MerchantReturnFiniteReturnWindow' && !isset($profile['days']))
        ) {
            return [];
        }

        $return = [
            '@type' => 'MerchantReturnPolicy', 'applicableCountry' => $profile['countries'],
            'returnPolicyCategory' => self::SCHEMA . $policy,
        ];
        if ($policy === 'MerchantReturnNotPermitted') {
            return $return;
        }
        if ($policy === 'MerchantReturnFiniteReturnWindow') {
            $return['merchantReturnDays'] = $profile['days'];
        }
        if (!empty($profile['methods'])) {
            $return['returnMethod'] = array_map(static fn (string $method): string => self::SCHEMA . match ($method) {
                'mail' => 'ReturnByMail', 'store' => 'ReturnInStore', 'kiosk' => 'ReturnAtKiosk',
            }, $profile['methods']);
        }
        if (!empty($profile['fees'])) {
            $return['returnFees'] = self::SCHEMA . match ($profile['fees']) {
                'free' => 'FreeReturn', 'customer' => 'ReturnFeesCustomerResponsibility', 'shipping' => 'ReturnShippingFees',
            };
        }
        if (($profile['fees'] ?? '') === 'shipping' && isset($profile['shipping_fee'])) {
            $return['returnShippingFeesAmount'] = [
                '@type' => 'MonetaryAmount', 'value' => $profile['shipping_fee'], 'currency' => $currency,
            ];
        }
        return $return;
    }

    private function publicAttribute(Product $product, string $code): mixed
    {
        $attribute = $product->getResource()->getAttribute($code);
        return $attribute && $attribute->getIsVisibleOnFront() ? $product->getData($code) : null;
    }
}
