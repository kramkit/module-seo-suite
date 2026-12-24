<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Faq;

use KramKit\SeoSuite\Block\Faq\QuestionDraft;
use KramKit\SeoSuite\Model\Faq\Participation;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Throwable;

class Submit extends PostAction
{
    public function __construct(
        RequestInterface $request,
        Participation $participation,
        StoreManagerInterface $stores,
        RedirectFactory $redirects,
        ManagerInterface $messages,
        LoggerInterface $logger,
        Validator $validator,
        private readonly QuestionDraft $draft
    ) {
        parent::__construct($request, $participation, $stores, $redirects, $messages, $logger, $validator);
    }

    public function execute(): ResultInterface
    {
        $context = [];
        try {
            $this->validateFormKey();
            if ($this->request->getParam('fax_number', '') === '') {
                $type = $this->request->getParam('type', 'landing');
                $target = $this->request->getParam('target');
                $context = QuestionDraft::context($type, $target);
                $question = $this->request->getParam('question');
                $this->draft->keep($context, $question);
                $this->participation->submit($this->stores->getStore(), $question, $type, $target);
                $this->draft->keep($context, null);
            }
            $this->messages->addSuccessMessage(__('Your question was received for review.'));
        } catch (LocalizedException $error) {
            $this->messages->addErrorMessage($error->getMessage());
        } catch (Throwable $error) {
            $this->logger->error('Could not save the FAQ submission.', ['exception' => $error]);
            $this->messages->addErrorMessage(__('Could not submit the question.'));
        }
        return $this->redirects->create()->setPath('kramkitseo/faq/ask', ['_query' => $context]);
    }
}
