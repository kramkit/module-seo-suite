<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Resolver;

use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Faq\Questions;
use KramKit\SeoSuite\Model\Page\Markup;
use KramKit\SeoSuite\Model\Url\CatalogRoute;
use KramKit\SeoSuite\Model\Url\CategoryBreadcrumbs;
use KramKit\SeoSuite\Model\Url\CmsHierarchy;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Cms\Api\GetPageByIdentifierInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use KramKit\SeoSuite\Model\Page\Composer;
use KramKit\SeoSuite\Model\Page\EntityData;
use KramKit\SeoSuite\Model\Page\Indexing;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use KramKit\SeoSuite\Model\Source\Robots;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Cms\Api\GetUtilityPageIdentifiersInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;

class Page implements ResolverInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Source $source,
        private readonly ProductRepositoryInterface $products,
        private readonly CategoryRepositoryInterface $categories,
        private readonly PageRepositoryInterface $pages,
        private readonly GetUtilityPageIdentifiersInterface $utility,
        private readonly ScopeConfigInterface $scope,
        private readonly EntityData $entities,
        private readonly Composer $composer,
        private readonly GetPageByIdentifierInterface $byIdentifier,
        private readonly CatalogRoute $routes,
        private readonly CmsHierarchy $hierarchy,
        private readonly ProductAttributeRepositoryInterface $attributes,
        private readonly Questions $questions,
        private readonly CategoryBreadcrumbs $breadcrumbs,
        private readonly Markup $markup,
        private readonly Indexing $indexing
    ) {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $store = $context->getExtensionAttributes()->getStore();
        $storeId = (int) $store->getId();
        if (!$storeId || !$this->config->enabled($storeId)) {
            return null;
        }

        $home = explode('|', (string) $this->scope->getValue(
            'web/default/cms_home_page', ScopeInterface::SCOPE_STORE, $storeId
        ))[0];
        $type = strtolower($args['entity'] ?? '');
        $id = (int) ($args['id'] ?? 0);
        $path = $args['path'] ?? '';
        $page = $args['page'] ?? 1;
        $filters = $args['filters'] ?? [];
        if ($value !== null && $field->getName() === 'kramkit_seo') {
            $model = $value['model'] ?? null;
            $type = match (true) {
                isset($value['page_id']) => 'cms',
                $model instanceof Category, isset($value['level']) => 'category',
                $model instanceof Product, isset($value['sku']) => 'product',
                default => ''
            };
            $id = (int) ($value['page_id'] ?? $value['entity_id'] ?? $value['id'] ?? $model?->getId());
        } elseif ($field->getName() === 'kramkitSeoRoute') {
            if ($path === '' || $path[0] !== '/' || strlen($path) > 1024 || strpbrk($path, '?#') !== false) {
                return null;
            }
            $rewrite = $this->routes->lookup($path, $storeId);
            if ($rewrite && !$rewrite->getRedirectType() && in_array($rewrite->getEntityType(), ['product', 'category', 'cms-page'], true)) {
                $type = $rewrite->getEntityType() === 'cms-page' ? 'cms' : $rewrite->getEntityType();
                $id = (int) $rewrite->getEntityId();
            } else {
                try {
                    $id = (int) $this->byIdentifier->execute($path === '/' ? $home : trim($path, '/'), $storeId)->getId();
                    $type = 'cms';
                } catch (NoSuchEntityException) {
                    $type = $this->composer->pathType($path, $storeId);
                }
            }
        }
        if ($page < 1 || $page > 10000 || count($filters) > 20
            || ($type !== 'category' && ($filters || $page > 1))) {
            throw new GraphQlInputException(__('Invalid SEO page parameters.'));
        }
        if (in_array($type, ['landing', 'brand'], true)) {
            $entity = new DataObject();
            $ctx = ['type' => $type, 'id' => 0, 'path' => $path, 'filters' => []];
            $data = ['name' => '', 'store' => $store->getName(), 'website' => $store->getWebsite()->getName()];
            $original = ['title' => '', 'description' => '', 'keywords' => '', 'h1' => ''];
        } else {
            if (!$type || $id <= 0) {
                return null;
            }
            $row = $this->source->read($store, $type, [$id])->current();
            if (!$row || !$row['request_path']) {
                return null;
            }
            $entity = match ($type) {
                'product' => $this->products->getById($id, false, $storeId),
                'category' => $this->categories->get($id, $storeId),
                'cms' => $this->pages->getById($id)
            };
            $path = '/' . ltrim($row['request_path'], '/');
            if ($type === 'cms') {
                if ($home === $row['request_path']) {
                    $path = '/';
                    $type = 'home';
                } elseif (in_array($row['request_path'], $this->utility->execute(), true)) {
                    return null;
                } else {
                    $path = '/' . $this->hierarchy->path($id, $row['request_path'], $storeId);
                }
            }
            if ($filters) {
                if (!$this->config->flag('indexing/filters', $storeId)) {
                    return null;
                }
                $type = 'filtered';
            }
            [$ctx, $data, $original] = $this->entities->build($entity, $store, $type, $path);
            $ctx['identifier'] = $row['request_path'];
            [$ctx['filters'], $data['filters']] = $this->filters($filters);
            $data['page'] = $page > 1 ? $page : '';
        }
        $base = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK);
        $url = rtrim($base, '/') . $path;
        $ctx += compact('url', 'base', 'page');
        $resolved = $this->composer->resolve($ctx, $data, $original, $storeId);
        if ($type !== 'filtered') {
            $custom = (string) $entity->getData('kramkit_seo_canonical');
            if (Rules::validUrl($custom, true, true)) {
                $resolved['canonical'] = $custom;
            }
            $directive = $entity->getData('kramkit_seo_robots');
            if (in_array($directive, Robots::VALUES, true)) {
                $resolved['robots'] = $directive;
            }
            if ($entity->getData('kramkit_seo_heading')) {
                $resolved['h1'] = Text::clean((string) $entity->getData('kramkit_seo_heading'));
            }
        }
        $robots = $resolved['robots'] ?? $this->indexing->robots($ctx);
        $robots = $robots ?: (string) $this->scope->getValue(
            'design/search_engine_robots/default_robots', ScopeInterface::SCOPE_STORE, $storeId
        );
        $decision = $this->indexing->decision($store, $ctx, $resolved, $robots);
        $links = [];
        foreach ($decision['links'] as $code => $href) {
            $links[] = ['language' => $code, 'url' => $href];
        }
        $title = $resolved['title'] ?? Text::clean((string) ($original['title'] ?: $data['name']));
        $description = $resolved['description'] ?? Text::clean((string) $original['description']);
        $questions = $this->questions->forPage($storeId, $type, $id, $path);
        if ($questions) {
            $ctx['faq'] = $this->questions->feature('schema', $storeId) ? $questions : [];
        }
        $crumbs = [['name' => (string) $store->getName(), 'url' => $base]];
        if ($entity instanceof Product) {
            foreach ($this->breadcrumbs->trail($entity) ?? [] as $item) {
                if (!empty($item['link'])) {
                    $crumbs[] = ['name' => $item['label'], 'url' => $item['link']];
                }
            }
        } elseif ($entity instanceof Category) {
            foreach ($entity->getParentCategories() as $parent) {
                if ($parent->getId() != $id && $parent->getLevel() > 1 && $parent->getIsActive()) {
                    $crumbs[] = ['name' => $parent->getName(), 'url' => $parent->getUrl()];
                }
            }
        }
        if ($type !== 'home') {
            $crumbs[] = ['name' => $data['name'] ?: $title, 'url' => $url];
        }
        $ctx += compact('title', 'description', 'robots') + [
            'breadcrumbs' => $crumbs, 'product_schema' => $resolved['product_schema'] ?? ''
        ];
        $result = $this->markup->headless($entity, $store, $ctx, $decision['canonical'] ?? $url);
        $social = [];
        foreach ($result['social'] as $name => $content) {
            $social[] = ['name' => $name, 'value' => $content];
        }
        return compact('title', 'description', 'robots', 'questions', 'social') + [
            'keywords' => $resolved['keywords'] ?? Text::clean((string) $original['keywords']),
            'heading' => $resolved['h1'] ?? ($original['h1'] ?: $data['name']),
            'canonical' => $decision['canonical'], 'alternates' => $links,
            'breadcrumbs' => array_map(static fn($c) => ['title' => $c['name'], 'url' => $c['url']], $crumbs),
            'cms_block' => $resolved['cms_block'] ?? null,
            'image_alt' => $resolved['alt'] ?? $original['alt'] ?? null,
            'json_ld' => json_encode(['@context' => 'https://schema.org', '@graph' => $result['json']],
                JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        ];
    }

    private function filters(array $input): array
    {
        $values = $labels = [];
        foreach ($input as $filter) {
            $code = $filter['code'];
            $parts = explode(',', $filter['value']);
            if (!preg_match('/^[a-z][a-z0-9_]{0,59}$/D', $code) || isset($values[$code]) || count($parts) > 20) {
                throw new GraphQlInputException(__('Invalid SEO filter.'));
            }
            foreach (array_unique($parts) as $option) {
                if ($option === '' || !$this->routes->validFilter($code, $option)) {
                    throw new GraphQlInputException(__('Invalid SEO filter.'));
                }
                $attribute = $this->attributes->get($code);
                $label = $attribute->getFrontendInput() === 'price' ? $option : $attribute->getSource()->getOptionText($option);
                $labels[] = is_scalar($label) ? Text::clean((string) $label) : $option;
            }
            $values[$code] = implode(',', array_unique($parts));
        }
        return [$values, implode(', ', $labels)];
    }
}
