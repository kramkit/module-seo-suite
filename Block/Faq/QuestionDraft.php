<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Faq;

use KramKit\SeoSuite\Model\Faq\Fields;
use Magento\Customer\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

final class QuestionDraft implements ArgumentInterface
{
    private const KEY = 'kramkit_faq_retry';

    public function __construct(
        private readonly Session $session,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public static function context(mixed $type, mixed $target): array
    {
        if ($type === 'landing') {
            return [];
        }
        if (in_array($type, Fields::TYPES, true)) {
            return ['type' => $type, 'target' => (string) Fields::id($target)];
        }
        if ($type === 'path' && is_string($target)) {
            return ['type' => $type, 'target' => Fields::path($target)];
        }
        throw new LocalizedException(__('Invalid FAQ question context.'));
    }

    public function keep(array $context, mixed $question): void
    {
        $this->session->unsetData(self::KEY);
        if (is_string($question) && mb_check_encoding($question, 'UTF-8') && mb_strlen($question, 'UTF-8') <= 255) {
            $this->session->setData(self::KEY, [
                'store' => (int) $this->stores->getStore()->getId(),
                'context' => $context,
                'text' => $question,
            ]);
        }
    }

    public function read(mixed $type, mixed $target): string
    {
        $draft = $this->session->getData(self::KEY);
        if (!is_array($draft) || $draft['store'] !== (int) $this->stores->getStore()->getId()) {
            return '';
        }
        try {
            if ($draft['context'] !== self::context($type, $target)) {
                return '';
            }
        } catch (LocalizedException) {
            return '';
        }
        $this->session->unsetData(self::KEY);
        return $draft['text'];
    }
}
