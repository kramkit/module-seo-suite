<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Controller\Adminhtml\Draft;

use KramKit\SeoSuite\Model\Draft\Queue;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_SeoSuite::draft';

    public function __construct(Action\Context $context, private readonly Queue $queue)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $request = $this->getRequest();
        $store = (int) $request->getPost('store');
        try {
            $op = $request->getPost('operation');
            if (in_array($op, ['apply', 'reject'], true)) {
                $choice = $request->getPost('choice');
                if ($op === 'apply' && (!is_string($choice) || !ctype_digit($choice))) {
                    throw new LocalizedException(__('Select an available text option.'));
                }
                $this->queue->review(
                    $store,
                    (int) $request->getPost('draft'),
                    $op === 'apply' ? (int) $choice : null,
                    $this->_authorization
                );
                $this->messageManager->addSuccessMessage(__('Review saved.'));
            } else {
                $count = $this->queue->submit(
                    $store,
                    (string) $request->getPost('type'),
                    preg_split('/[,\s]+/', (string) $request->getPost('ids'), -1, PREG_SPLIT_NO_EMPTY),
                    (string) $request->getPost('field'),
                    (string) $op
                );
                $this->messageManager->addSuccessMessage(__('%1 requests queued.', $count));
            }
        } catch (\Throwable $error) {
            $summary = $error instanceof LocalizedException
                ? $error->getMessage()
                : __('Could not save the content review.');
            $this->messageManager->addErrorMessage($summary);
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index', ['store' => $store]);
    }
}
