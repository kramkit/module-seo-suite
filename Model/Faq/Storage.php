<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

class Storage
{
    public const ENTRY = 'kramkit_seo_faq_entry';
    public const ENTRY_VALUE = 'kramkit_seo_faq_entry_value';
    public const GROUP = 'kramkit_seo_faq_group';
    public const GROUP_VALUE = 'kramkit_seo_faq_group_value';
    public const ITEM = 'kramkit_seo_faq_item';
    public const TARGET = 'kramkit_seo_faq_target';
    public const VOTE = 'kramkit_seo_faq_vote';
    public const CACHE_TAG = 'KRAMKIT_SEO_FAQ';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function db(): AdapterInterface
    {
        return $this->resource->getConnection();
    }

    public function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
