<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Magento\Framework\DataObject\IdentityInterface;

class CacheTags implements IdentityInterface
{
    /** @param list<string> $tags */
    public function __construct(private readonly array $tags)
    {
    }

    public function getIdentities(): array
    {
        return $this->tags;
    }
}
