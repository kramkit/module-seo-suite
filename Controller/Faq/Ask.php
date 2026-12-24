<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Faq;

use Magento\Framework\Controller\ResultInterface;

class Ask extends PageAction
{
    public function execute(): ResultInterface
    {
        return $this->questions->feature('submissions', $this->storeId())
            ? $this->page((string) __('Ask a Question'))
            : $this->missing();
    }
}
