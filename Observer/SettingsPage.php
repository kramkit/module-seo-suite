<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Observer;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

final class SettingsPage implements ObserverInterface
{
    public function __construct(private readonly RequestInterface $request)
    {
    }

    public function execute(Observer $observer): void
    {
        if (strtolower((string) $observer->getEvent()->getFullActionName()) === 'adminhtml_system_config_edit'
            && $this->request->getParam('section') === 'kramkit_seo'
        ) {
            $observer->getEvent()->getLayout()->getUpdate()->addHandle('kramkitseo_preferences');
        }
    }
}
