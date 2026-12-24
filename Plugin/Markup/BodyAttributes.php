<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Markup;

use KramKit\SeoSuite\Model\Page\Markup\Microdata;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Page\Config\Renderer;

final class BodyAttributes
{
    public function __construct(private readonly Microdata $microdata)
    {
    }

    public function afterRenderElementAttributes(Renderer $subject, string $html, string $elementType): string
    {
        return $elementType === Config::ELEMENT_TYPE_BODY ? $this->microdata->body($html) : $html;
    }
}
