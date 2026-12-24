<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Landing;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\Store;

class Publisher
{
    private const LOCK = 'kramkit_seo_landing_profiles';

    public function __construct(
        private readonly Config $config,
        private readonly Profiles $profiles,
        private readonly Ownership $ownership,
        private readonly Pages $pages,
        private readonly LockManagerInterface $lock
    ) {
    }

    public function run(Store $store, ?string $json = null, bool $apply = false): array
    {
        $storeId = (int) $store->getId();
        if ($storeId <= 0 || !$store->isActive() || !$this->config->enabled($storeId)
            || !$this->config->flag('landing_profiles/enabled', $storeId)
        ) {
            throw new LocalizedException(__('Enable landing and brand profiles in an active store view first.'));
        }

        $profiles = $this->profiles->parse($json ?? $this->config->value('landing_profiles/profiles', $storeId));
        $desired = [];
        $identifiers = [];
        foreach ($profiles as $identity => $profile) {
            $fields = $this->profiles->render($profile, $store);
            $identifier = $fields['identifier'];
            if (isset($identifiers[$identifier])) {
                throw new LocalizedException(__('Several landing profiles generate the URL path %1.', $identifier));
            }
            $identifiers[$identifier] = $identifier;
            $desired[$identity] = $fields;
        }
        if ($desired === []) {
            return [];
        }

        $identifiers = array_values($identifiers);
        $plan = $apply ? $this->apply($storeId, $desired, $identifiers) : $this->plan($storeId, $desired, $identifiers);
        foreach (array_keys($plan) as $identity) {
            unset($plan[$identity]['page']);
        }
        return $plan;
    }

    private function apply(int $storeId, array $desired, array $identifiers): array
    {
        if (!$this->lock->lock(self::LOCK, 0)) {
            throw new LocalizedException(__('Another landing profile update is running.'));
        }
        try {
            $managed = $this->pages->managed($this->ownership->prefix($storeId));
            $ids = array_values(array_map(static fn ($page) => (int) $page->getId(), $managed));
            return $this->pages->transaction($identifiers, $ids, function () use ($storeId, $desired, $identifiers): array {
                $plan = $this->plan($storeId, $desired, $identifiers);
                foreach ($plan as $identity => $row) {
                    if ($row['action'] !== 'unchanged') {
                        $plan[$identity]['page_id'] = $this->pages->save($row['page'], $storeId, $row['fields']);
                    }
                }
                return $plan;
            });
        } finally {
            $this->lock->unlock(self::LOCK);
        }
    }

    private function plan(int $storeId, array $desired, array $identifiers): array
    {
        $existing = [];
        foreach ($this->pages->managed($this->ownership->prefix($storeId)) as $page) {
            $identity = $this->ownership->identify($page, $storeId);
            if ($identity === null || !isset($desired[$identity])) {
                continue;
            }
            if (isset($existing[$identity]) || !$this->pages->onlyAssignedTo($page, $storeId)
                || !$this->ownership->unchanged($page, $storeId)
            ) {
                throw new LocalizedException(__('The CMS page for profile %1 was edited or has conflicting ownership.', $identity));
            }
            $existing[$identity] = $page;
        }

        $currentPaths = [];
        foreach ($this->pages->matching($identifiers, $storeId) as $page) {
            $currentPaths[strtolower((string) $page->getIdentifier())][] = (int) $page->getId();
        }

        $plan = [];
        foreach ($desired as $identity => $fields) {
            $page = $existing[$identity] ?? null;
            $identifier = $fields['identifier'];
            $occupied = $currentPaths[$identifier] ?? [];
            if (array_diff($occupied, [(int) $page?->getId()])) {
                throw new LocalizedException(__('The URL path %1 is already in use.', $identifier));
            }
            $this->pages->assertAvailable($identifier, $storeId, $page);
            $fields['content'] = $this->ownership->stamp($storeId, $identity, $fields);
            $action = $page === null ? 'create' : ($page->getContent() === $fields['content'] ? 'unchanged' : 'update');
            $plan[$identity] = ['action' => $action, 'page' => $page, 'page_id' => $page?->getId(), 'fields' => $fields];
        }
        return $plan;
    }
}
