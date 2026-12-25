<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\Markup\Analytics;
use KramKit\SeoSuite\Model\Page\Markup\Breadcrumbs;
use KramKit\SeoSuite\Model\Page\Markup\Business;
use KramKit\SeoSuite\Model\Page\Markup\Microdata;
use KramKit\SeoSuite\Model\Page\Markup\Options;
use KramKit\SeoSuite\Model\Page\Markup\Pictures;
use KramKit\SeoSuite\Model\Page\Markup\Social;
use KramKit\SeoSuite\Model\Page\Markup\StructuredRules;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Framework\View\Page\Config as Head;
use Magento\Store\Model\Store;

final class Markup
{
    public function __construct(
        private readonly Config $config,
        private readonly Options $options,
        private readonly Pictures $pictures,
        private readonly ProductGraph $products,
        private readonly Business $business,
        private readonly Social $social,
        private readonly Breadcrumbs $breadcrumbs,
        private readonly Analytics $analytics,
        private readonly Microdata $microdata,
        private readonly array $publicCatalog = []
    ) {
    }

    public function prepare(Head $head, DataObject $entity, Store $store, array $ctx, string $url): array
    {
        $ctx += [
            'title' => Text::clean((string) $head->getTitle()->get()),
            'description' => Text::clean((string) $head->getDescription()),
            'robots' => (string) $head->getRobots(),
        ];
        $nativeId = $head->getElementAttribute(Head::ELEMENT_TYPE_BODY, 'itemid');
        if (is_string($nativeId) && Breadcrumbs::publicUrl($nativeId)) {
            $ctx['product_id'] = $nativeId;
        }

        $data = $this->assemble($entity, $store, $ctx, $url);
        if ($data['product_graph'] && !$data['product_group'] && !$nativeId
            && str_ends_with((string) $head->getElementAttribute(Head::ELEMENT_TYPE_BODY, 'itemtype'), '/Product')
        ) {
            $head->setElementAttribute(
                Head::ELEMENT_TYPE_BODY,
                'itemid',
                htmlspecialchars($data['product_graph'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            );
        }

        $cards = $this->social->apply(
            $head,
            $entity,
            $store,
            (string) ($ctx['type'] ?? ''),
            $data['url'],
            $data['title'],
            $data['description'],
            $data['image']
        );
        unset($data['title'], $data['description'], $data['image'], $data['url']);
        $action = $entity instanceof Product ? $this->publicAction($entity, (int) $store->getId()) : 'allow';
        return $data + $cards + [
            'analytics' => $this->analytics->settings($store, $ctx),
            'public_offer' => $action === 'allow',
        ];
    }

    /** Head-independent graph for GraphQL and other consumers of the current storefront entity. */
    public function graph(DataObject $entity, Store $store, array $ctx, string $url): array
    {
        return $this->config->enabled((int) $store->getId()) ? $this->assemble($entity, $store, $ctx, $url)['json'] : [];
    }

    /** @return array{json: array, social: array<string, string>} */
    public function headless(DataObject $entity, Store $store, array $ctx, string $url): array
    {
        if (!$this->config->enabled((int) $store->getId())) {
            return ['json' => [], 'social' => []];
        }

        $data = $this->assemble($entity, $store, $ctx, $url);
        return [
            'json' => $data['json'],
            'social' => $this->social->metadata(
                $entity,
                $store,
                (string) ($ctx['type'] ?? ''),
                $data['url'],
                $data['title'],
                $data['description'],
                $data['image']
            ),
        ];
    }

    public function activateNativeMarkupPolicy(DataObject $entity, Store $store, array $prepared): void
    {
        if (!$entity instanceof Product || empty($prepared['product_graph'])) {
            return;
        }

        $hasRatings = false;
        foreach ($prepared['json'] as $node) {
            if (($node['@id'] ?? null) === $prepared['product_graph'] && isset($node['aggregateRating'])) {
                $hasRatings = true;
                break;
            }
        }

        $storeId = (int) $store->getId();
        $this->microdata->activate(
            (int) $entity->getId(),
            $this->config->flag('markup_advanced/suppress_native_product', $storeId),
            $hasRatings && $this->config->flag('markup_advanced/suppress_native_review', $storeId)
        );
    }

    public function needsListing(Store $store, array $ctx): bool
    {
        $storeId = (int) $store->getId();
        $type = (string) ($ctx['type'] ?? '');
        $profile = $this->pageProfile($storeId, $type);
        return in_array($type, ['category', 'filtered', 'landing', 'brand'], true)
            && $this->pageEnabled($profile, $ctx, $storeId)
            && ($profile['items'] ?? false);
    }

    private function assemble(DataObject $entity, Store $store, array $ctx, string $url): array
    {
        $storeId = (int) $store->getId();
        $type = (string) ($ctx['type'] ?? ($entity instanceof Product ? 'product' : 'cms'));
        $title = $this->text($ctx['title'] ?? ($entity->getData('meta_title') ?: $entity->getData('name') ?: $entity->getData('title')));
        $description = $this->text($ctx['description'] ?? $entity->getData('meta_description'));
        $image = $this->image($entity, $store, $storeId);
        $base = (string) ($ctx['base'] ?? $store->getBaseUrl());
        $base = Breadcrumbs::publicUrl($base) ? rtrim(explode('?', explode('#', $base, 2)[0], 2)[0], '/') . '/' : '';
        $url = Breadcrumbs::publicUrl($url) ? explode('#', $url, 2)[0] : $base;
        $json = $faq = [];
        $productGraph = $productGroup = $breadcrumbGraph = false;
        $action = $entity instanceof Product ? $this->publicAction($entity, $storeId) : 'allow';
        if ($base === '' || $url === '' || $action === 'hide' || $action === 'price'
            || ($entity instanceof Category
                && ($this->publicCatalog['policy'] ?? null)?->categoryHidden((int) $entity->getId(), $storeId))
        ) {
            return ['json' => [], 'faq' => [], 'product_graph' => false, 'product_group' => false, 'breadcrumb_graph' => false]
                + compact('title', 'description', 'image', 'url');
        }

        $business = $this->business->nodes($store, $type, $base);
        $json = $business['nodes'];
        $crumbs = $this->config->flag('markup_advanced/breadcrumbs', $storeId)
            ? $this->breadcrumbs->node($store, $ctx, $title, $url, $base)
            : null;
        if ($crumbs !== null && isset($this->publicCatalog['urls'])) {
            $links = [];
            foreach ($crumbs['itemListElement'] as $crumb) {
                if ($this->publicCatalog['urls']->allows($crumb['item'], $storeId)) {
                    $crumb['position'] = count($links) + 1;
                    $links[] = $crumb;
                }
            }
            $crumbs = count($links) < 2 ? null : array_replace($crumbs, ['itemListElement' => $links]);
        }
        $website = $business['website'];

        $productSchema = match ($ctx['product_schema'] ?? '') {
            'enable' => true,
            'disable' => false,
            default => $this->config->flag('markup/product', $storeId),
        };
        if ($entity instanceof Product && $productSchema) {
            $item = $this->products->build($entity, $store, $url, $image, $business['seller']);
            if ($item !== []) {
                $productGroup = $item['@type'] === 'ProductGroup';
                $preparedId = $ctx['product_id'] ?? null;
                $productGraph = $productGroup
                    ? $url . '#product-group'
                    : (is_string($preparedId) && Breadcrumbs::publicUrl($preparedId) ? $preparedId : $url . '#product');
                $json[] = ['@id' => $productGraph] + $item;
            }
        }

        $profile = $this->pageProfile($storeId, $type);
        $dates = $this->config->flag('markup_advanced/entity_dates', $storeId) ? $this->dates($entity) : [];
        $page = !$entity instanceof Product && $this->pageEnabled($profile, $ctx, $storeId);
        if ($page || ($productGraph && $dates !== [])) {
            $collection = in_array($type, ['category', 'filtered'], true)
                || (in_array($type, ['landing', 'brand'], true) && ($profile['items'] ?? false));
            $node = self::filled([
                '@type' => $collection ? 'CollectionPage' : 'WebPage', '@id' => $url . '#webpage',
                'name' => $title, 'description' => ($profile['description'] ?? true) ? $description : '',
                'url' => $url, 'image' => $image,
                'isPartOf' => $website ? ['@id' => $website] : null,
                'breadcrumb' => $crumbs ? ['@id' => $crumbs['@id']] : null,
            ]) + $dates;
            if ($productGraph) {
                $node['mainEntity'] = ['@id' => $productGraph];
            } elseif (($profile['items'] ?? false) && in_array($type, ['category', 'filtered', 'landing', 'brand'], true)) {
                $list = $this->listing($ctx['items'] ?? [], $store, $profile, $url, $business['seller']);
                if ($list !== null) {
                    $node['mainEntity'] = $list;
                }
            }
            $json[] = $node;
        }

        $faq = $this->questions($ctx, $storeId);
        if ($faq !== []) {
            $entries = [];
            foreach ($faq as $question => $answer) {
                $entries[] = [
                    '@type' => 'Question', 'name' => $question,
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer],
                ];
            }
            $json[] = ['@type' => 'FAQPage', '@id' => $url . '#faq', 'mainEntity' => $entries];
        }
        if ($crumbs !== null) {
            $json[] = $crumbs;
            $breadcrumbGraph = true;
        }

        $rules = $this->options->get('structured_rules', $storeId);
        if ($rules && $action === 'allow') {
            $json = StructuredRules::apply($json, $rules, $type, (string) ($ctx['path'] ?? '/'), [
                'title' => $title, 'description' => $description, 'url' => $url, 'image' => $image,
                'store' => (string) $store->getName(), 'sku' => $entity instanceof Product ? (string) $entity->getSku() : '',
            ]);
        }

        return ['product_graph' => $productGraph, 'product_group' => $productGroup, 'breadcrumb_graph' => $breadcrumbGraph]
            + compact('json', 'faq', 'title', 'description', 'image', 'url');
    }

    private function publicAction(Product $product, int $storeId): string
    {
        return ($this->publicCatalog['policy'] ?? null)?->action((int) $product->getId(), $storeId) ?? 'allow';
    }

    private function listing(mixed $products, Store $store, array $profile, string $url, ?string $seller): ?array
    {
        if (!is_iterable($products)) {
            return null;
        }
        $items = $seen = [];
        foreach ($products as $product) {
            if (!$product instanceof Product || !$product->getId() || isset($seen[$product->getId()])
                || (int) $product->getVisibility() === 1 || (int) $product->getStatus() === 2
            ) {
                continue;
            }

            $link = (string) $product->getUrlModel()->getUrl($product, ['_ignore_category' => true, '_nosid' => true]);
            if (!Breadcrumbs::publicUrl($link)) {
                continue;
            }
            $item = $this->products->listing($product, $store, $link, $profile['image'] ?? 'base', $profile['offers'] ?? false, $seller);
            if (empty($item['name'])) {
                continue;
            }
            $seen[$product->getId()] = true;
            $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'url' => $link, 'item' => $item];
            if (count($items) >= ($profile['limit'] ?? 20)) {
                break;
            }
        }

        return $items === [] ? null : [
            '@type' => 'ItemList', '@id' => $url . '#products', 'itemListElement' => $items,
        ];
    }

    private function pageProfile(int $storeId, string $type): array
    {
        $profiles = $this->options->get('pages', $storeId);
        return ($profiles[$type] ?? []) + match ($type) {
            'filtered' => $profiles['category'] ?? [],
            'brand' => $profiles['landing'] ?? [],
            default => [],
        };
    }

    private function pageEnabled(array $profile, array $ctx, int $storeId): bool
    {
        $type = $ctx['type'] ?? '';
        $enabled = $profile['enabled'] ?? $this->config->flag('markup/pages', $storeId);
        if ($type === 'search') {
            return false;
        }
        return $enabled && !(in_array($type, ['category', 'filtered', 'landing', 'brand'], true)
            && ($profile['noindex_restriction'] ?? true) && str_contains(strtoupper((string) ($ctx['robots'] ?? '')), 'NOINDEX'));
    }

    /** @return array<string, string> */
    private function questions(array $ctx, int $storeId): array
    {
        $questions = array_key_exists('faq', $ctx)
            ? $ctx['faq']
            : (Rules::decode($this->config->value('markup/faq', $storeId), false)[$ctx['path'] ?? ''] ?? []);
        if (!is_array($questions)) {
            return [];
        }

        $faq = [];
        foreach ($questions as $question => $answer) {
            if (is_int($question) && is_array($answer)) {
                $question = $answer['question'] ?? $answer['name'] ?? '';
                $answer = $answer['answer'] ?? $answer['text'] ?? '';
            }
            $question = is_string($question) ? $this->text($question) : '';
            $answer = is_string($answer) ? $this->text($answer) : '';
            if ($question !== '' && $answer !== '' && mb_strlen($question, 'UTF-8') <= 400
                && mb_strlen($answer, 'UTF-8') <= 6000 && !isset($faq[$question])
            ) {
                $faq[$question] = $answer;
            }
            if (count($faq) >= 30) {
                break;
            }
        }
        return $faq;
    }

    private function image(DataObject $entity, Store $store, int $storeId): string
    {
        $site = $this->options->get('site', $storeId);
        $fallback = $site['image'] ?? $this->config->value('markup/image', $storeId);
        return $this->pictures->forEntity($entity, $store, 'base', Breadcrumbs::publicUrl($fallback) ? $fallback : '');
    }

    private function dates(DataObject $entity): array
    {
        $dates = [];
        foreach (['dateCreated' => ['created_at', 'creation_time'], 'dateModified' => ['updated_at', 'update_time']] as $key => $codes) {
            foreach ($codes as $code) {
                $value = (string) $entity->getData($code);
                if (preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})(?:[ T]|\z)/D', $value, $match) === 1
                    && checkdate((int) $match[2], (int) $match[3], (int) $match[1])
                ) {
                    $dates[$key] = substr($value, 0, 10);
                    break;
                }
            }
        }
        if (isset($dates['dateCreated'], $dates['dateModified']) && $dates['dateModified'] < $dates['dateCreated']) {
            unset($dates['dateModified']);
        }
        return $dates;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? Text::clean((string) $value) : '';
    }

    private static function filled(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
