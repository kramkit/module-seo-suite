<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page\Markup;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class ConfigBackend extends Value
{
    public function beforeSave()
    {
        try {
            Options::parse(basename((string) $this->getPath()), (string) $this->getValue());
        } catch (\InvalidArgumentException $exception) {
            throw new LocalizedException(__('Invalid markup profile. %1', $exception->getMessage()), $exception);
        }
        return parent::beforeSave();
    }
}
