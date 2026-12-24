<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

class Scope
{
    public function __construct(private readonly StoreManagerInterface $stores)
    {
    }

    /** @return list<StoreInterface> */
    public function active(): array
    {
        $active = array_filter(
            $this->stores->getStores(),
            static fn (StoreInterface $store): bool => (int) $store->getId() > 0 && (bool) $store->getIsActive()
        );
        usort($active, static fn (StoreInterface $a, StoreInterface $b): int => $a->getId() <=> $b->getId());
        return $active;
    }

    public function findGridStore(string $selector): ?StoreInterface
    {
        if ($selector === (string) Store::DEFAULT_STORE_ID) {
            return $this->stores->getStore(Store::DEFAULT_STORE_ID);
        }

        return $this->find($selector);
    }

    public function find(string $selector): ?StoreInterface
    {
        $active = $this->active();
        foreach ($active as $store) {
            if ($store->getCode() === $selector) {
                return $store;
            }
        }
        foreach ($active as $store) {
            if ((string) $store->getId() === $selector) {
                return $store;
            }
        }

        return null;
    }
}
