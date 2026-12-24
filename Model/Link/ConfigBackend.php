<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Link;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb as Collection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

class ConfigBackend extends Value
{
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly RuleCsv $csv,
        ?AbstractResource $resource = null,
        ?Collection $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    public function beforeSave()
    {
        $field = basename((string) $this->getPath());
        $value = (string) $this->getValue();
        switch ($field) {
            case 'external_hosts':
                External::hosts($value);
                break;
            case 'limit':
                $this->requireInteger($value, 0, 50);
                break;
            case 'limit_product':
            case 'limit_category':
            case 'limit_cms_page':
            case 'limit_cms_block':
            case 'limit_landing':
            case 'default_quota':
                if ($value !== '') {
                    $this->requireInteger($value, 0, 50);
                }
                break;
            case 'default_priority':
                if ($value !== '') {
                    $this->requireInteger($value, 0, 100);
                }
                break;
            case 'default_target':
                if (!in_array($value, RuleParser::WINDOWS, true)) {
                    throw new LocalizedException(__('Use _self, _blank or an empty link target window.'));
                }
                break;
            case 'default_rel':
                RuleParser::linkRelations($value, '');
                break;
            case 'crosslinks_enabled':
            case 'redirects_enabled':
            case 'default_status':
                if (!in_array($value, ['0', '1'], true)) {
                    throw new LocalizedException(__('Use 0 or 1 for the link setting.'));
                }
                break;
            case 'deleted_retention':
                $this->requireInteger($value, 30, 365);
                break;
            case 'deleted_priority':
                $this->requireInteger($value, 0, 4294967295);
                break;
            case 'deleted_mode':
                if (!in_array($value, ['product', 'priority'], true)) {
                    throw new LocalizedException(__('Choose product or priority as the deleted product destination mode.'));
                }
                break;
            case 'deleted_status':
                if (!in_array($value, ['301', '302'], true)) {
                    throw new LocalizedException(__('Use redirect status 301 or 302.'));
                }
                break;
            default:
                $this->csv->validate($field, $value);
        }

        return parent::beforeSave();
    }

    private function requireInteger(string $value, int $min, int $max): void
    {
        if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
            throw new LocalizedException(__('Enter an integer between %1 and %2.', $min, $max));
        }
    }
}
