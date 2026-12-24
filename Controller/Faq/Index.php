<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Faq;

use Magento\Framework\Controller\ResultInterface;

class Index extends PageAction
{
    public function execute(): ResultInterface
    {
        return $this->questions->feature('landing', $this->storeId())
            ? $this->page((string) __('Shopper help and answers'))
            : $this->missing();
    }
}
