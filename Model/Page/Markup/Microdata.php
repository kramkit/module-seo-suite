<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page\Markup;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

final class Microdata implements ResetAfterRequestInterface
{
    private int $productId = 0;
    private bool $body = false;
    private bool $reviews = false;

    public function activate(int $productId, bool $body, bool $reviews): void
    {
        $this->productId = $productId;
        $this->body = $productId > 0 && $body;
        $this->reviews = $productId > 0 && $reviews;
    }

    public function body(string $attributes): string
    {
        if (!$this->body || !preg_match('~(?:^|\s)itemtype="https?://schema\.org/Product"~', $attributes)) {
            return $attributes;
        }
        return ltrim($this->removeAttributes(' ' . $attributes));
    }

    public function reviews(int $id, string $html): string
    {
        if (!$this->reviews || $id !== $this->productId) {
            return $html;
        }
        return preg_replace_callback(
            '~<(?:a|div|span|meta|p)\b(?:[^<>"\x27]|"[^"]*"|\x27[^\x27]*\x27)*>~i',
            fn (array $match): string => $this->removeAttributes($match[0]),
            $html
        ) ?? $html;
    }

    public function _resetState(): void
    {
        $this->activate(0, false, false);
    }

    private function removeAttributes(string $tag): string
    {
        return preg_replace(
            '~"[^"]*"(*SKIP)(*F)|\x27[^\x27]*\x27(*SKIP)(*F)|\s+item(?:prop|scope|type|id|ref)'
            . '(?=\s|[>/=]|\z)(?:\s*=\s*(?:"[^"]*"|\x27[^\x27]*\x27|[^\s>"\x27]+))?~i',
            '',
            $tag
        ) ?? $tag;
    }
}
