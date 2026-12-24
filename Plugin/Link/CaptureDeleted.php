<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Link;

use KramKit\SeoSuite\Model\Link\DeletedRedirects;
use Magento\Catalog\Model\Product;
use Magento\CatalogUrlRewrite\Observer\ProductProcessUrlRewriteRemovingObserver;
use Magento\Framework\Event\Observer;
use Psr\Log\LoggerInterface;

final class CaptureDeleted
{
    public function __construct(
        private readonly DeletedRedirects $redirects,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeExecute(ProductProcessUrlRewriteRemovingObserver $subject, Observer $observer): void
    {
        $product = $observer->getEvent()->getProduct();
        if (!$product instanceof Product) {
            return;
        }

        try {
            $this->redirects->capture($product);
        } catch (\Throwable $exception) {
            $this->logger->error('Unable to record deleted product redirects.', ['exception' => $exception]);
        }
    }
}
