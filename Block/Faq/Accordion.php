<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Faq;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Faq\Context as FaqContext;
use KramKit\SeoSuite\Model\Faq\Questions;
use KramKit\SeoSuite\Model\Faq\Storage;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;

class Accordion extends Template implements IdentityInterface
{
    public function __construct(
        Context $context,
        protected readonly Questions $questions,
        private readonly FaqContext $faqContext,
        private readonly StoreManagerInterface $stores,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getIdentities(): array
    {
        return $this->questions->enabled($this->storeId()) ? [Storage::CACHE_TAG] : [];
    }

    public function entries(): array
    {
        $context = $this->faqContext->current();
        return $context === null ? [] : $this->questions->forPage(
            $this->storeId(),
            $context['type'],
            $context['id'],
            $context['path']
        );
    }

    public function titleText(): string
    {
        return trim($this->config->value('faq/title', $this->storeId())) ?: (string) __('Shopper help and answers');
    }

    public function descriptionText(): string
    {
        return $this->config->value('faq/description', $this->storeId());
    }

    public function feature(string $key): bool
    {
        return $this->questions->feature($key, $this->storeId());
    }

    public function answersLimit(): int
    {
        return max(0, min(50, (int) $this->config->value('faq/visible_answers', $this->storeId())));
    }

    public function schema(array $rows): array
    {
        return $this->feature('schema') ? Questions::schema($rows) : [];
    }

    public function askUrl(array $rows = []): string
    {
        if (!$this->feature('submissions')) {
            return '';
        }
        $context = $this->faqContext->current();
        if ($context === null || ($context['type'] === 'path' && $rows === [])) {
            return '';
        }

        $type = $context['type'];
        $params = ['type' => $type, 'target' => $type === 'path' ? $context['path'] : $context['id']];
        return $this->getUrl('kramkitseo/faq/ask', ['_query' => $params, '_nosid' => true]);
    }

    protected function storeId(): int
    {
        return (int) $this->stores->getStore()->getId();
    }
}
