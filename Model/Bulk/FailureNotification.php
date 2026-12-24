<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\App\Area;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;
use Throwable;

class FailureNotification
{
    private const GROUP = 'bulk_notifications/';
    private const TEMPLATE = 'kramkit_seo_template_job_error';

    public function __construct(
        private readonly Config $config,
        private readonly TransportBuilder $mail,
        private readonly LoggerInterface $logger
    ) {
    }

    public function send(Store $store): void
    {
        $storeId = (int) $store->getId();
        try {
            if (!$this->config->flag(self::GROUP . 'enabled', $storeId)) {
                return;
            }

            $recipient = trim($this->config->value(self::GROUP . 'recipient', $storeId));
            if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                $this->logger->warning('SEO template error email has no valid recipient.', ['store_id' => $storeId]);
                return;
            }
            $sender = trim($this->config->value(self::GROUP . 'sender', $storeId)) ?: 'general';

            $this->mail->setTemplateIdentifier(self::TEMPLATE)
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
                ->setTemplateVars(['store_name' => (string) $store->getName(), 'store_id' => $storeId])
                ->setFromByScope($sender, $storeId)
                ->addTo($recipient)
                ->getTransport()
                ->sendMessage();
        } catch (Throwable $exception) {
            $this->logger->error('Could not send the SEO template error email.', [
                'store_id' => $storeId,
                'exception' => $exception,
            ]);
        }
    }
}
