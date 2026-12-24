<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Draft;

use Magento\Framework\Data\OptionSourceInterface;

final class Provider implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [['value' => 'openai', 'label' => 'OpenAI'], ['value' => 'gemini', 'label' => 'Google Gemini']];
    }
}
