<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Magento\Framework\Data\Collection\AbstractDb;

class EntityExclusions
{
    public const ATTRIBUTE = 'kramkit_seo_exclude';

    public static function apply(AbstractDb $collection, string $feature): void
    {
        $collection->addFieldToFilter(self::ATTRIBUTE, [['null' => true], ['nfinset' => $feature]]);
    }
}
