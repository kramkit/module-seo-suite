<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Url;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Link\StorePath;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager;
use Magento\Store\Model\ScopeInterface;

final class Settings
{
    public function __construct(
        private readonly Config $config,
        private readonly ScopeConfigInterface $scope,
        private readonly Manager $modules,
        private readonly StorePath $paths
    ) {
    }

    /** @return array{codec: Codec, filters: bool, pager: bool, query: bool, reverse: bool}|null */
    public function options(int $storeId): ?array
    {
        if ($storeId <= 0 || !$this->config->enabled($storeId)) {
            return null;
        }

        $filters = $this->config->flag('urls/filters', $storeId);
        $pager = $this->config->flag('urls/pager', $storeId);
        $reverse = $this->config->flag('urls/reverse', $storeId);
        if (
            (!$filters && !$pager && !$reverse)
            || ($this->modules->isEnabled('KramKit_LayerNavigation') && $this->scope->isSetFlag(
                'kramkit_navigation/general/enabled',
                ScopeInterface::SCOPE_STORE,
                $storeId
            ))
            || $this->config->flag('urls/external_owner', $storeId)
        ) {
            return null;
        }

        try {
            return [
                'codec' => new Codec(
                    $this->paths,
                    $this->config->value('urls/filter_segment', $storeId) ?: 'l',
                    $this->config->value('urls/page_segment', $storeId) ?: 'p',
                    Codec::parseAliases($this->config->value('urls/aliases', $storeId))
                ),
                'filters' => $filters,
                'pager' => $pager,
                'query' => $this->config->flag('urls/redirect_query', $storeId),
                'reverse' => $reverse,
            ];
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
