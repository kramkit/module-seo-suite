<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page\Markup;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Store\Model\Store;

final class Business
{
    public function __construct(private readonly Config $config, private readonly Options $options)
    {
    }

    /** @return array{nodes: list<array>, website: ?string, seller: ?string} */
    public function nodes(Store $store, string $type, string $base): array
    {
        $storeId = (int) $store->getId();
        $website = $this->config->flag('markup/website', $storeId);
        $site = $this->options->get('site', $storeId);
        $profile = $this->options->get('seller', $storeId);
        $seller = $profile['enabled'] ?? $website;
        $sellerId = $seller ? $base . '#organization' : null;
        $websiteId = $website ? $base . '#website' : null;
        $nodes = [];

        if ($website) {
            $node = [
                '@type' => 'WebSite', '@id' => $websiteId, 'url' => $base,
                'name' => Text::clean((string) ($site['name'] ?? $store->getName())),
            ];
            if (!empty($site['description'])) {
                $node['description'] = Text::clean($site['description']);
            }
            if (!empty($site['image'])) {
                $node['image'] = $site['image'];
            }
            if ($sellerId !== null) {
                $node['publisher'] = ['@id' => $sellerId];
            }
            if ($site['search'] ?? false) {
                $node['potentialAction'] = [
                    '@type' => 'SearchAction',
                    'target' => [
                        '@type' => 'EntryPoint',
                        'urlTemplate' => rtrim($base, '/') . '/catalogsearch/result/?q={search_term_string}',
                    ],
                    'query-input' => 'required name=search_term_string',
                ];
            }
            $nodes[] = $node;
        }

        if ($seller && (($profile['scope'] ?? 'all') === 'all' || $type === 'home')) {
            $legacy = Rules::decode($this->config->value('markup/organization', $storeId), false);
            $name = $profile['name'] ?? ($this->config->value('markup/seller', $storeId) ?: $store->getName());
            $node = [
                '@type' => $profile['type'] ?? (is_string($legacy['@type'] ?? null) ? $legacy['@type'] : 'Organization'),
                '@id' => $sellerId, 'url' => $base, 'name' => Text::clean((string) $name),
            ];
            foreach ([
                'description' => 'description', 'image' => 'image', 'opening_hours' => 'openingHours',
                'same_as' => 'sameAs', 'phone' => 'telephone', 'fax' => 'faxNumber',
                'email' => 'email', 'price_range' => 'priceRange',
            ] as $key => $property) {
                if (!empty($profile[$key])) {
                    $node[$property] = $profile[$key];
                }
            }

            if (!empty($profile['image'])) {
                $node['logo'] = $profile['image'];
            }
            $address = [];
            foreach ([
                'country' => 'addressCountry', 'location' => 'addressLocality', 'region' => 'addressRegion',
                'street' => 'streetAddress', 'postal_code' => 'postalCode',
            ] as $key => $property) {
                if (!empty($profile[$key])) {
                    $address[$property] = Text::clean($profile[$key]);
                }
            }
            if ($address !== []) {
                $node['address'] = ['@type' => 'PostalAddress'] + $address;
            }
            unset($legacy['@id'], $legacy['@context'], $legacy['@graph'], $legacy['@type']);
            $nodes[] = $node + $legacy;
        }

        return ['nodes' => $nodes, 'website' => $websiteId, 'seller' => $sellerId];
    }
}
