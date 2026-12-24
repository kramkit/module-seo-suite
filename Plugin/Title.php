<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin;

use Magento\Framework\View\Page\Title as PageTitle;

final class Title
{
    private ?PageTitle $managed = null;
    private string $resolved = '';

    public function replace(PageTitle $title, string $value): void
    {
        $this->managed = $title;
        $this->resolved = $value;
    }

    public function manages(PageTitle $title): bool
    {
        return $title === $this->managed;
    }

    public function afterGet(PageTitle $subject, string $result): string
    {
        return $subject === $this->managed ? $this->resolved : $result;
    }
}
