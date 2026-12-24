<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Faq;

use KramKit\SeoSuite\Model\Faq\Fields;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;

class Feedback extends PageAction
{
    public function execute(): ResultInterface
    {
        try {
            $answer = Fields::id($this->request->getParam('answer'));
        } catch (LocalizedException) {
            return $this->missing();
        }

        return $this->questions->canVote($this->storeId(), $answer)
            ? $this->page((string) __('FAQ Answer Feedback'))
            : $this->missing();
    }
}
