<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Config;

use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Source\Robots;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class Directives extends Value
{
    public function beforeSave(): static
    {
        $actions = basename((string) $this->getPath()) === 'action_robots';
        $pattern = $actions ? '/^[a-zA-Z0-9_]{3,180}$/D' : '/^(?:\*|[a-z][a-z0-9_]{0,59})(?:\[\])?$/D';
        foreach (Rules::decode((string) $this->getValue(), false) as $key => $directive) {
            if (!is_string($key) || !preg_match($pattern, $key) || !in_array($directive, Robots::VALUES, true)
                || ($actions && !str_starts_with($directive, 'NOINDEX'))) {
                throw new LocalizedException(__('Invalid robots directive or selector.'));
            }
        }
        return parent::beforeSave();
    }
}
