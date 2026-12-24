<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Media\Config;
use Magento\Framework\Exception\NoSuchEntityException;

class VideoEntries
{
    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly Config $media
    ) {
    }

    /** @return list<array{title: string, description: string, player: string, thumbnail: string}> */
    public function get(int $productId, int $storeId): array
    {
        try {
            $product = $this->products->getById($productId, false, $storeId);
        } catch (NoSuchEntityException) {
            return [];
        }
        $videos = [];
        foreach ($product->getMediaGalleryEntries() ?? [] as $entry) {
            if ($entry->isDisabled() || $entry->getMediaType() !== 'external-video' || !$entry->getFile()) {
                continue;
            }
            $extension = $entry->getExtensionAttributes();
            $video = $extension && method_exists($extension, 'getVideoContent') ? $extension->getVideoContent() : null;
            if (!$video) {
                continue;
            }
            $player = self::player((string) $video->getVideoUrl());
            $title = mb_substr(trim(strip_tags((string) $video->getVideoTitle())), 0, 100);
            $description = mb_substr(trim(strip_tags((string) $video->getVideoDescription())), 0, 2048);
            $thumbnail = $this->media->getMediaUrl($entry->getFile());
            if ($player !== null && $title !== '' && $description !== '' && RichXml::webUrl($thumbnail)) {
                $videos[] = compact('title', 'description', 'player', 'thumbnail');
            }
        }
        return $videos;
    }

    public static function player(string $url): ?string
    {
        if (!RichXml::webUrl($url)) {
            return null;
        }
        $parts = parse_url($url);
        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '';
        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be'], true)) {
            $parameters = [];
            parse_str($parts['query'] ?? '', $parameters);
            $id = $path === '/watch' ? ($parameters['v'] ?? '') : basename($path);
            if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)) {
                return 'https://www.youtube.com/embed/' . $id;
            }
        }
        if (in_array($host, ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'], true)) {
            $id = basename($path);
            if ($id !== '' && ctype_digit($id)) {
                return 'https://player.vimeo.com/video/' . $id;
            }
        }
        return null;
    }
}
