<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Url;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class ConfigBackend extends Value
{
    public function beforeSave()
    {
        $value = (string) $this->getValue();
        try {
            switch (basename((string) $this->getPath())) {
                case 'aliases':
                    Codec::parseAliases($value);
                    break;
                case 'breadcrumb_priority':
                    CategoryBreadcrumbs::parsePriorities($value);
                    break;
                case 'breadcrumb_mode':
                    if (!in_array($value, ['native', 'shortest', 'longest'], true)) {
                        throw new \InvalidArgumentException('Choose native, shortest or longest.');
                    }
                    break;
                default:
                    if (!Codec::validSegment($value)) {
                        throw new \InvalidArgumentException('Use a lowercase URL slug beginning with a letter.');
                    }
            }
        } catch (\InvalidArgumentException $exception) {
            throw new LocalizedException(__($exception->getMessage()), $exception);
        }
        return parent::beforeSave();
    }
}
