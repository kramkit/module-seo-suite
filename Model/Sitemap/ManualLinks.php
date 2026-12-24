<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Magento\Framework\UrlInterface;

class ManualLinks
{
    public function __construct(private readonly UrlInterface $url)
    {
    }

    /** @return list<array{title: string, url: string}> */
    public function get(string $configured, int $storeId, bool $allowExternal = false): array
    {
        $links = [];
        foreach (preg_split('/\r\n|\r|\n/', $configured) as $row) {
            $fields = array_map('trim', explode('|', $row, 2));
            if (count($fields) !== 2 || $fields[0] === '' || $fields[1] === '') {
                continue;
            }
            [$path, $title] = $fields;
            $internal = Paths::parse($path);
            if ($internal !== []) {
                $path = $this->url->getUrl('', ['_direct' => reset($internal), '_scope' => $storeId, '_nosid' => true]);
            } elseif (!$allowExternal || !self::isWebUrl($path)) {
                continue;
            }
            $links[$path] = ['title' => $title, 'url' => $path];
        }
        return array_values($links);
    }

    /** @return list<int> */
    public static function invalidLines(string $configured, bool $allowExternal): array
    {
        $invalid = [];
        foreach (preg_split('/\r\n|\r|\n/', $configured) as $index => $row) {
            if (trim($row) === '') {
                continue;
            }
            $fields = array_map('trim', explode('|', $row, 2));
            if (
                count($fields) !== 2 || $fields[1] === ''
                || (Paths::parse($fields[0]) === [] && !($allowExternal && self::isWebUrl($fields[0])))
            ) {
                $invalid[] = $index + 1;
            }
        }
        return $invalid;
    }

    private static function isWebUrl(string $url): bool
    {
        if (!filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, '\\')) {
            return false;
        }
        $parts = parse_url($url);
        return in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }
}
