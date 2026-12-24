<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\View\Asset\Repository;

class Stylesheet
{
    private const ASSET = 'KramKit_SeoSuite::sitemap/sitemap.xsl';

    public function __construct(
        private readonly Config $config,
        private readonly Repository $assets
    ) {
    }

    public function enabled(int $storeId): bool
    {
        return $this->config->flag('sitemap/xml_stylesheet', $storeId);
    }

    public function url(): string
    {
        return $this->assets->getUrl(self::ASSET);
    }

    public function contents(): string
    {
        return $this->assets->createAsset(self::ASSET)->getContent();
    }

    public function instruction(string $href): string
    {
        return 'type="text/xsl" href="' . htmlspecialchars($href, ENT_QUOTES | ENT_XML1, 'UTF-8') . '"';
    }
}
