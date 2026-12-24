<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Page\Markup;

use KramKit\SeoSuite\Model\Page\Rules;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Media\Config as Media;
use Magento\Framework\DataObject;
use Magento\Store\Model\Store;

final class Pictures
{
    public function __construct(private readonly Media $media)
    {
    }

    public function forEntity(DataObject $entity, Store $store, string $mode = 'base', string $fallback = ''): string
    {
        if ($entity instanceof Product) {
            $attribute = match ($mode) {
                'small_image', 'thumbnail' => $mode,
                default => 'image',
            };
            if ($mode === 'gallery') {
                $gallery = $this->gallery($entity);
                if ($gallery !== []) {
                    return $gallery[0];
                }
            }

            $image = $this->productFile((string) $entity->getData($attribute));
            if ($image === '' && $attribute !== 'image') {
                $image = $this->productFile((string) $entity->getData('image'));
            }
            return $image !== '' ? $image : $fallback;
        }

        if ($entity instanceof Category && $entity->getImage()) {
            $url = (string) $entity->getImageUrl();
            if (Rules::validUrl($url, false, true)) {
                $base = parse_url($store->getBaseUrl('web'));
                if (isset($base['scheme'], $base['host'])) {
                    $url = $base['scheme'] . '://' . $base['host']
                        . (isset($base['port']) ? ':' . $base['port'] : '') . $url;
                }
            }
            if (Rules::validUrl($url, true, false)) {
                return $url;
            }
        }

        return $fallback;
    }

    /** @return list<string> */
    public function gallery(Product $product): array
    {
        $images = [];
        foreach ($product->getMediaGalleryImages() ?: [] as $entry) {
            if (!$entry->getDisabled() && $entry->getMediaType() !== 'external-video') {
                $url = $this->productFile((string) $entry->getFile());
                if ($url !== '') {
                    $images[$url] = true;
                }
            }
            if (count($images) >= 25) {
                break;
            }
        }
        return array_keys($images);
    }

    private function productFile(string $file): string
    {
        if ($file === '' || $file === 'no_selection' || !Rules::validUrl('/' . ltrim($file, '/'), false, true)) {
            return '';
        }

        $url = $this->media->getMediaUrl($file);
        return Rules::validUrl($url, true, false) ? $url : '';
    }
}
