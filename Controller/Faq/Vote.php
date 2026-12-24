<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Faq;

use KramKit\SeoSuite\Model\Faq\Fields;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Throwable;

class Vote extends PostAction
{
    public function execute(): ResultInterface
    {
        $answer = null;
        try {
            $this->validateFormKey();
            $answer = Fields::id($this->request->getParam('answer'));
            $choice = $this->request->getParam('choice');
            $this->participation->vote(
                (int) $this->stores->getStore()->getId(),
                $answer,
                is_string($choice) ? $choice : ''
            );
            $this->messages->addSuccessMessage(__('Your feedback was saved.'));
        } catch (LocalizedException $error) {
            $this->messages->addErrorMessage($error->getMessage());
        } catch (Throwable $error) {
            $this->logger->error('Could not save FAQ feedback.', ['exception' => $error]);
            $this->messages->addErrorMessage(__('Could not save your FAQ feedback.'));
        }
        return $answer === null
            ? $this->redirects->create()->setPath('')
            : $this->redirects->create()->setPath('kramkitseo/faq/feedback', ['answer' => $answer]);
    }
}
