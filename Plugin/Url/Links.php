<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Url;

use KramKit\SeoSuite\Model\Url\FriendlyLinks;
use Magento\Framework\App\Request\Http;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

final class Links
{
    public function __construct(
        private readonly Http $request,
        private readonly StoreManagerInterface $stores,
        private readonly FriendlyLinks $links
    ) {
    }

    public function afterGetUrl(object $subject, mixed $url): mixed
    {
        return $this->rewrite($url);
    }

    public function afterGetRemoveUrl(object $subject, mixed $url): mixed
    {
        return $this->rewrite($url);
    }

    public function afterGetClearLinkUrl(object $subject, mixed $url): mixed
    {
        return $this->rewrite($url);
    }

    public function afterGetPagerUrl(object $subject, mixed $url): mixed
    {
        return $this->rewrite($url);
    }

    public function afterBuildUrl(object $subject, mixed $url): mixed
    {
        return $this->rewrite($url);
    }

    private function rewrite(mixed $url): mixed
    {
        if (!is_string($url) || $this->request->getFullActionName() !== 'catalog_category_view') {
            return $url;
        }

        $store = $this->stores->getStore();
        return $store instanceof Store ? $this->links->rewrite($url, $store) : $url;
    }
}
