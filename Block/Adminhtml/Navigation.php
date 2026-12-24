<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use Magento\Backend\Block\Template;

class Navigation extends Template
{
    public function links(): array
    {
        $request = $this->getRequest();
        $id = filter_var($request->getParam('store'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $settingsScope = ['section' => 'kramkit_seo'];
        if ($id) {
            $store = $this->_storeManager->getStores()[$id] ?? null;
            if ($store) {
                $settingsScope += ['website' => $store->getWebsiteId(), 'store' => $id];
            }
        }
        $links = [];
        foreach ([
            'overview' => ['audit', __('Store overview')],
            'audit' => ['audit', __('Page checks')],
            'templates' => ['templates', __('Bulk changes')],
            'draft' => ['draft', __('Writing queue')],
            'faq' => ['faq', __('Help library')],
            'llms' => ['llms', __('AI files')],
            'retired' => ['retired', __('Retired product URLs')],
            'config' => ['config', __('Store rules')]
        ] as $name => [$permission, $text]) {
            if (!$this->_authorization->isAllowed('KramKit_SeoSuite::' . $permission)) {
                continue;
            }
            $settings = $name === 'config';
            $params = $id ? ['store' => $id] : [];
            $links[] = [
                'label' => $text,
                'url' => $settings
                    ? $this->getUrl('adminhtml/system_config/edit', $settingsScope)
                    : $this->getUrl('kramkitseo/' . $name . '/index', $params),
                'current' => $settings ? $request->getParam('section') === 'kramkit_seo' : $name === $request->getControllerName()
            ];
        }
        return $links;
    }
}
