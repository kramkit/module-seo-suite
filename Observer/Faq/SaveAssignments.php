<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Observer\Faq;

use KramKit\SeoSuite\Controller\Adminhtml\Faq\Edit;
use KramKit\SeoSuite\Model\Faq\Management;
use KramKit\SeoSuite\Model\Faq\Placement;
use KramKit\SeoSuite\Model\Faq\Settings;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Cms\Model\Page;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;

class SaveAssignments implements ObserverInterface
{
    public function __construct(
        private readonly Placement $placement,
        private readonly Management $management,
        private readonly Settings $settings,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $entity = $event->getDataObject() ?? $event->getObject() ?? $event->getEntity();
        if (!$entity instanceof Product && !$entity instanceof Category && !$entity instanceof Page) {
            return;
        }
        if (!in_array($entity->getData(Placement::APPLY_FIELD), ['1', 1, true], true)) {
            return;
        }
        if (!$this->authorization->isAllowed(Edit::ADMIN_RESOURCE)) {
            throw new LocalizedException(__('You are not permitted to edit FAQ assignments.'));
        }

        $type = match (true) {
            $entity instanceof Product => 'product',
            $entity instanceof Category => 'category',
            default => 'cms',
        };
        $store = $entity instanceof Page ? 0 : (int) $entity->getStoreId();
        if (!$this->settings->inlineEnabled($type, $store)) {
            return;
        }
        $ids = Placement::groupIds($entity->getData(Placement::GROUPS_FIELD));
        $this->placement->replace($type, (int) $entity->getId(), $store, $ids);
        $entity->getResource()->addCommitCallback($this->management->invalidate(...));
        $entity->unsetData(Placement::GROUPS_FIELD);
        $entity->unsetData(Placement::APPLY_FIELD);
    }
}
