<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Observer;

use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Source\Robots;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;

final class ValidateEntity implements ObserverInterface
{
    public function execute(Observer $observer): void
    {
        $entity = $observer->getEvent()->getDataObject() ?? $observer->getEvent()->getObject();
        if (!$entity) {
            return;
        }
        $target = $entity->getData('kramkit_seo_canonical');
        if ($target && (!is_string($target) || strlen($target) > 255 || !Rules::validUrl($target, true, true))) {
            throw new LocalizedException(__('Enter an HTTP(S) URL or a store path beginning with /.'));
        }
        $robots = $entity->getData('kramkit_seo_robots');
        if ($robots && !in_array($robots, Robots::VALUES, true)) {
            throw new LocalizedException(__('Select a valid robots directive.'));
        }
        $list = $entity->getData('kramkit_seo_exclude');
        if (is_array($list)) {
            $list = array_filter($list);
            if (array_diff($list, ['html','xml','llms','links'])) {
                throw new LocalizedException(__('Invalid SEO exclusion.'));
            }
            $entity->setData('kramkit_seo_exclude', implode(',', $list));
        }
    }
}
