<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Extensions;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Store\Model\StoreManagerInterface;

final class Feedback
{
    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly StoreManagerInterface $stores,
        private readonly Notices $notices,
        private readonly TransportBuilder $mail
    ) {
    }

    public function recipient(): string
    {
        $address = trim((string) $this->config->getValue(Config::PREFIX . 'extensions/recipient'));
        return filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : '';
    }

    public static function validate(array $data, array $installed, string $recipient): array
    {
        if ($recipient === '' || ($data['recipient'] ?? null) !== $recipient || ($data['confirm'] ?? null) !== '1') {
            throw new LocalizedException(__('Review and confirm the feedback recipient.'));
        }
        $module = $data['extension'] ?? null;
        $contact = $data['contact'] ?? null;
        $rating = $data['rating'] ?? null;
        $text = $data['feedback'] ?? null;
        if (!is_string($module) || !isset($installed[$module])
            || !is_string($contact) || !filter_var($contact, FILTER_VALIDATE_EMAIL)
            || !is_string($rating) || !preg_match('/^[1-5]$/D', $rating)
            || !is_string($text) || !mb_check_encoding($text, 'UTF-8') || trim($text) === ''
            || mb_strlen($text) > 3000 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $text)
        ) {
            throw new LocalizedException(__('Check the extension, rating, contact email and message.'));
        }
        return [
            'extension' => $module,
            'version' => $installed[$module]['version'],
            'rating' => $rating,
            'contact' => $contact,
            'feedback' => trim($text)
        ];
    }

    public function send(array $data): void
    {
        $address = $this->recipient();
        $vars = self::validate($data, $this->notices->installed(), $address);
        $storeId = (int) $this->stores->getDefaultStoreView()->getId();
        $this->mail->setTemplateIdentifier('kramkit_seo_feedback')
            ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
            ->setTemplateVars($vars)
            ->setFromByScope('general', $storeId)
            ->addTo($address)
            ->getTransport()
            ->sendMessage();
    }
}
