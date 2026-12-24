<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

final class Config
{
    public const PREFIX = 'kramkit_seo/';

    public function __construct(private readonly ScopeConfigInterface $scope)
    {
    }

    public function enabled(?int $storeId = null): bool
    {
        return $this->flag('general/enabled', $storeId);
    }

    public function flag(string $path, ?int $storeId = null): bool
    {
        return $this->scope->isSetFlag(self::PREFIX . $path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function value(string $path, ?int $storeId = null): string
    {
        return (string) $this->scope->getValue(self::PREFIX . $path, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
