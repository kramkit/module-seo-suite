<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Magento\Framework\Acl\Builder;
use Magento\Framework\Acl\Role\CurrentRoleContext;
use Magento\Framework\Exception\LocalizedException;
use Magento\User\Model\UserFactory;

class RepairAccess
{
    public function __construct(
        private readonly UserFactory $users,
        private readonly Builder $builder,
        private readonly CurrentRoleContext $context
    ) {
    }

    /** Cron runs without the session that originally submitted this plan. */
    public function assertAllowed(int $owner, bool $write): void
    {
        $user = $this->users->create()->load($owner);
        $role = (int) $user->getAclRole();
        $denied = new LocalizedException(__('You are not permitted to save SEO template changes.'));
        if (!$user->getId() || !$user->getIsActive() || !$role) {
            throw $denied;
        }
        $previous = $this->context->getRoleId();
        try {
            $this->context->setRoleId($role);
            $this->builder->resetRuntimeAcl();
            $acl = $this->builder->getAcl();
            foreach ($write ? ['templates', 'audit', 'edit'] : ['templates', 'audit'] as $right) {
                if (!$acl->isAllowed((string) $role, 'KramKit_SeoSuite::' . $right)) {
                    throw $denied;
                }
            }
        } finally {
            $this->context->setRoleId($previous);
            $this->builder->resetRuntimeAcl();
        }
    }
}
