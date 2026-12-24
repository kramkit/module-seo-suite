<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Impact;

use Magento\Framework\Exception\LocalizedException;

final class ScanExpired extends LocalizedException
{
    public function __construct()
    {
        parent::__construct(__('This comparison is no longer current. Compare the rules again.'));
    }
}
