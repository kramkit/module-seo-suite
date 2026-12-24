<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Api;

interface FaqInterface
{
    /**
     * Return public FAQ content for an entity in the requested storefront store view.
     *
     * @param string $entityType
     * @param int $entityId
     * @return \KramKit\SeoSuite\Api\Data\Faq\QuestionInterface[]
     */
    public function forEntity(string $entityType, int $entityId): array;
}
