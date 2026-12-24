<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page\Markup;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\EntityData;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Framework\View\Page\Config as Head;
use Magento\Store\Model\Store;

final class Social
{
    public function __construct(
        private readonly Config $config,
        private readonly Options $options,
        private readonly EntityData $attributes,
        private readonly Pictures $pictures
    ) {
    }

    /** @return array{replace_product_og: bool, facebook_app_id: string} */
    public function apply(
        Head $head,
        DataObject $entity,
        Store $store,
        string $type,
        string $url,
        string $title,
        string $description,
        string $image
    ): array {
        $metadata = $this->metadata($entity, $store, $type, $url, $title, $description, $image);
        foreach ($metadata as $name => $value) {
            if ($name !== 'fb:app_id') {
                $head->setMetadata($name, $value);
            }
        }

        return [
            'replace_product_og' => $entity instanceof Product && isset($metadata['og:type']),
            'facebook_app_id' => $metadata['fb:app_id'] ?? '',
        ];
    }

    /** @return array<string, string> */
    public function metadata(
        DataObject $entity,
        Store $store,
        string $type,
        string $url,
        string $title,
        string $description,
        string $image
    ): array {
        $storeId = (int) $store->getId();
        $site = $this->options->get('site', $storeId);
        $openGraph = $this->profile($this->options->get('open_graph', $storeId), $type);
        $x = $this->options->get('x_cards', $storeId);
        $twitter = $this->profile($x, $type);
        $product = $entity instanceof Product;
        $og = $openGraph['enabled'] ?? ($this->config->flag('markup/og', $storeId)
            && (!$product || $this->config->flag('markup/social_product', $storeId)));
        $metadata = [];

        if ($og) {
            $locale = (string) $store->getConfig('general/locale/code');
            $metadata += $this->namespaced('og', [
                'type' => $product ? 'product' : 'website',
                'title' => $this->text($entity, $openGraph, 'title', $title),
                'description' => $this->text($entity, $openGraph, 'description', $description),
                'url' => $url, 'image' => $this->image($entity, $store, $openGraph, $image),
                'site_name' => Text::clean((string) ($site['name'] ?? $store->getName())),
                'locale' => preg_match('/\A[a-z]{2}_[A-Z]{2}\z/D', $locale) ? $locale : '',
            ]);
            if (!empty($site['fb_app_id'])) {
                $metadata['fb:app_id'] = $site['fb_app_id'];
            }
        }

        if ($twitter['enabled'] ?? $this->config->flag('markup/twitter', $storeId)) {
            $twitterImage = $this->image($entity, $store, $twitter, $image);
            $handle = $x['handle'] ?? $this->config->value('markup/handle', $storeId);
            $metadata += $this->namespaced('twitter', [
                'card' => $twitterImage !== '' ? 'summary_large_image' : 'summary',
                'title' => $this->text($entity, $twitter, 'title', $title),
                'description' => $this->text($entity, $twitter, 'description', $description),
                'image' => $twitterImage,
                'site' => preg_match('/\A@[A-Za-z0-9_]{1,15}\z/D', $handle) ? $handle : '',
                'creator' => $x['creator'] ?? '',
            ]);
        }

        return $metadata;
    }

    private function profile(array $values, string $type): array
    {
        return ($values[$type] ?? []) + match ($type) {
            'filtered' => $values['category'] ?? [],
            'brand' => $values['landing'] ?? [],
            default => [],
        };
    }

    private function image(DataObject $entity, Store $store, array $options, string $fallback): string
    {
        return $options['image_url'] ?? (isset($options['image'])
            ? $this->pictures->forEntity($entity, $store, $options['image'], $fallback) : $fallback);
    }

    private function text(DataObject $entity, array $options, string $field, string $fallback): string
    {
        $code = $options[$field . '_attribute'] ?? '';
        $value = '';
        if ($code !== '') {
            if ($entity instanceof Product) {
                $value = match ($code) {
                    'name' => Text::clean((string) $entity->getName()),
                    'meta_title', 'meta_description', 'description', 'short_description' => Text::clean((string) $entity->getData($code)),
                    default => $this->attributes->attribute($entity, $code),
                };
            } elseif (in_array($code, ['name', 'title', 'meta_title', 'meta_description', 'description', 'content_heading'], true)) {
                $raw = $entity->getData($code);
                $value = is_scalar($raw) ? Text::clean((string) $raw) : '';
            } elseif ($entity instanceof Category && preg_match('/\A[a-z][a-z0-9_]*\z/D', $code) === 1) {
                $attribute = $entity->getResource()->getAttribute($code);
                $raw = $attribute && $attribute->getIsVisibleOnFront() ? $attribute->getFrontend()->getValue($entity) : null;
                $value = is_scalar($raw) ? Text::clean((string) $raw) : '';
            }
        }

        $value = $value !== '' ? $value : $fallback;
        $length = $field === 'description' ? (int) ($options['description_limit'] ?? 0) : 0;
        return $length > 0 ? rtrim(mb_substr($value, 0, $length, 'UTF-8')) : $value;
    }

    private function namespaced(string $namespace, array $values): array
    {
        $result = [];
        foreach ($values as $name => $value) {
            if (is_string($value) && $value !== '') {
                $result[$namespace . ':' . $name] = $value;
            }
        }
        return $result;
    }
}
