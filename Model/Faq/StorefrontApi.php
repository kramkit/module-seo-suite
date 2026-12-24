<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use KramKit\SeoSuite\Api\FaqInterface;
use KramKit\SeoSuite\Model\Audit\Source;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

class StorefrontApi implements FaqInterface
{
    public function __construct(
        private readonly Source $source,
        private readonly Questions $questions,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function forEntity(string $entityType, int $entityId): array
    {
        $store = $this->stores->getStore();
        $storeId = (int) $store->getId();
        if ($entityType === 'block' && $entityId > 0) {
            return array_map(
                static fn (array $row): QuestionData => new QuestionData($row),
                $this->questions->forBlock($storeId, $entityId)
            );
        }
        if (!in_array($entityType, Fields::TYPES, true) || $entityId < 1) {
            throw new NoSuchEntityException(__('The FAQ page does not exist.'));
        }
        if (!$this->questions->enabled($storeId)) {
            return [];
        }
        $entity = $this->source->read($store, $entityType, [$entityId])->current();
        if ($entity === null) {
            throw new NoSuchEntityException(__('The FAQ page does not exist.'));
        }

        $path = isset($entity['request_path']) ? '/' . ltrim((string) $entity['request_path'], '/') : '';
        return array_map(
            static fn (array $row): QuestionData => new QuestionData($row),
            $this->questions->forPage($storeId, $entityType, $entityId, $path)
        );
    }
}
