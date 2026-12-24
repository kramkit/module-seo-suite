<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Resolver;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Sitemap\HtmlOptions;
use KramKit\SeoSuite\Model\Sitemap\Listing;
use KramKit\SeoSuite\Model\Sitemap\Section;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class Sitemap implements ResolverInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly HtmlOptions $options,
        private readonly Listing $listing
    ) {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $store = $context->getExtensionAttributes()->getStore();
        $id = (int) $store->getId();
        $section = Section::tryFrom(strtolower($args['section']));
        if (
            !$id || !$this->config->enabled($id) || !$this->config->flag('sitemap/html', $id)
            || !in_array($section, $this->options->sections($id), true)
        ) {
            return null;
        }
        $page = $this->listing->getPage($section, $args['page'], $id, (int) $store->getRootCategoryId());
        if (!$page) {
            throw new GraphQlInputException(__('Invalid sitemap page.'));
        }
        return ['current_page' => $page->number, 'total_pages' => $page->lastPage, 'items' => $page->links];
    }
}
