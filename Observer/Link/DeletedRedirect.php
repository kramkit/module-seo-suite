<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Observer\Link;

use KramKit\SeoSuite\Model\Link\DeletedRedirects;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as ResponseHttp;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

final class DeletedRedirect implements ObserverInterface
{
    public function __construct(
        private readonly DeletedRedirects $redirects,
        private readonly StoreManagerInterface $stores,
        private readonly ResponseHttp $response,
        private readonly ActionFlag $flag,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        $request = $observer->getEvent()->getRequest();
        if (
            !$request instanceof Http || !in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || $request->isAjax() || str_starts_with($request->getRequestUri(), '//')
        ) {
            return;
        }

        try {
            $store = $this->stores->getStore();
            $path = $request->getOriginalPathInfo() ?: '/';
            $result = $this->redirects->destination(
                $path,
                (int) $store->getId(),
                $store->getBaseUrl()
            );
            if ($result !== null) {
                $this->response->setRedirect($result['url'], $result['status']);
                $this->response->setHeader('Cache-Control', 'no-store', true);
                $this->response->setBody('');
                $this->flag->set('', ActionInterface::FLAG_NO_DISPATCH, true);
                $this->recordHit($path, (int) $store->getId(), $result['revision']);
            }
        } catch (\Throwable $exception) {
            $this->logger->warning('Unable to resolve deleted product redirect.', ['exception' => $exception]);
        }
    }

    private function recordHit(string $path, int $storeId, string $revision): void
    {
        try {
            $this->redirects->recordHit($path, $storeId, $revision);
        } catch (\Throwable $exception) {
            $this->logger->warning('Unable to count the retired URL response.', ['exception' => $exception]);
        }
    }
}
