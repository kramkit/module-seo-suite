<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Extensions;

use Magento\Framework\Exception\LocalizedException;

final class Feed
{
    public static function parse(string $text): array
    {
        if (trim($text) === '') {
            return [];
        }
        $error = new LocalizedException(__('Check the extension notice list, module names, versions and HTTPS links.'));
        if (strlen($text) > 131072) {
            throw $error;
        }
        try {
            $items = json_decode($text, false, 5, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw $error;
        }
        if (!is_array($items) || count($items) > 100) {
            throw $error;
        }
        $result = [];
        foreach ($items as $item) {
            if (!$item instanceof \stdClass) {
                throw $error;
            }
            $row = (array) $item;
            if (!is_string($row['module'] ?? null) || !preg_match('/^KramKit_[A-Za-z0-9]{1,70}$/D', $row['module'])
                || !in_array($row['kind'] ?? null, ['update', 'offer'], true)
                || !is_string($row['title'] ?? null) || trim($row['title']) === '' || mb_strlen($row['title']) > 120
                || !is_string($row['description'] ?? null) || trim($row['description']) === ''
                || mb_strlen($row['description']) > 2000 || preg_match('/[<>\x00-\x1F]/', $row['title'] . $row['description'])
                || ($row['kind'] === 'update' && (!is_string($row['version'] ?? null)
                    || !preg_match('/^\d{1,6}(?:\.\d{1,6}){1,3}$/D', $row['version'])))
                || (isset($row['url']) && (!is_string($row['url']) || !self::allowedUrl($row['url'])))
            ) {
                throw $error;
            }
            $result[] = $row;
        }
        return $result;
    }

    public static function newer(string $current, string $release): bool
    {
        return preg_match('/^v?\d+(?:\.\d+){1,3}(?:-(?:alpha|beta|rc)\.?\d*)?$/iD', $current)
            && version_compare(ltrim($current, 'vV'), $release, '<');
    }

    public static function allowedUrl(string $url): bool
    {
        return strlen($url) < 250 && preg_match('~\Ahttps://(?:www\.)?kramkit\.com/[A-Za-z0-9._/-]+\z~D', $url)
            && !str_contains($url, '..');
    }
}
