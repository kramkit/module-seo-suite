<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\RemoteStorage\Model\Config as RemoteStorageConfig;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;

class Publication
{
    private const REFRESH_HOURS = 'sitemap/xml_rich_refresh_hours';
    private const CHUNK_SIZE = 65536;
    private const PART_RETENTION = 86400;

    public function __construct(
        private readonly Config $config,
        private readonly RichXml $exporter,
        private readonly XmlDocumentValidator $validator,
        private readonly Stylesheet $stylesheet,
        private readonly LockManagerInterface $locks,
        private readonly Filesystem $localFilesystem,
        private readonly RemoteStorageConfig $remoteStorage,
        private readonly Filesystem $remoteFilesystem,
        private readonly LoggerInterface $logger
    ) {
    }

    public function publish(Store $store, bool $force = false): ?string
    {
        $storeId = (int) $store->getId();
        if (!$this->enabled($store, $storeId)) {
            if ($force) {
                throw new LocalizedException(__('Rich XML sitemap publication is disabled for this store view.'));
            }
            return null;
        }
        $hours = self::refreshHours($this->config->value(self::REFRESH_HOURS, $storeId));
        if (!$force && $hours === 0) {
            return null;
        }

        $lock = 'kramkit_seo_rich_sitemap_' . $storeId;
        if (!$this->locks->lock($lock, 0)) {
            if ($force) {
                throw new LocalizedException(__('The rich XML sitemap is already being published for this store view.'));
            }
            return null;
        }

        try {
            $directory = $this->directory($storeId);
            $path = $this->path($storeId);
            if (!$force && $directory->isFile($path)) {
                $modified = (int) ($directory->stat($path)['mtime'] ?? 0);
                if ($modified > time() - ($hours * 3600)) {
                    return null;
                }
            }
            $this->pruneParts($store, $directory, $path);
            $generation = sprintf('%010d', time()) . '-' . bin2hex(random_bytes(8));
            $this->publishFiles($store, $directory, $path, $generation);
            return $this->url($store, $path);
        } finally {
            $this->locks->unlock($lock);
        }
    }

    /** @return array{url: string, urls: int} */
    public function validatePublished(Store $store): array
    {
        $storeId = (int) $store->getId();
        $directory = $this->directory($storeId);
        $path = $this->path($storeId);
        if (!$directory->isFile($path)) {
            throw new LocalizedException(__('No rich XML sitemap has been published for this store view.'));
        }

        $base = $this->storeBase($store);
        $url = $this->url($store, $path);
        $file = $this->copyPublished($directory, $path);
        try {
            $parts = $this->validator->indexParts($file, $url);
            $count = $parts === null ? $this->validator->validate($file, $base) : 0;
        } finally {
            fclose($file);
        }
        foreach ($parts ?? [] as $part) {
            $file = $this->copyPublished($directory, dirname($path) . '/' . $part);
            try {
                $count += $this->validator->validate($file, $base);
            } finally {
                fclose($file);
            }
        }
        return ['url' => $url, 'urls' => $count];
    }

    private function publishFiles(Store $store, WriteInterface $directory, string $path, string $generation): void
    {
        $storeId = (int) $store->getId();
        $base = $this->storeBase($store);
        $style = $this->stylesheet->enabled($storeId) ? $this->stylesheet->contents() : null;
        $styleName = $style === null ? null : 'sitemap-' . substr(hash('sha256', $style), 0, 12) . '.xsl';
        $first = XmlParts::temporaryFile();
        $locations = [];
        $created = [];
        $publishing = false;
        try {
            foreach ($this->exporter->parts($store, $styleName) as $index => $file) {
                $this->validator->validate($file, $base);
                if ($index === 0) {
                    rewind($file);
                    if (stream_copy_to_stream($file, $first) !== fstat($file)['size']) {
                        throw new LocalizedException(__('The rich XML sitemap could not be written to storage.'));
                    }
                    continue;
                }
                if ($index === 1) {
                    $this->publishPart($store, $directory, $path, $generation, 1, $first, $locations, $created);
                }
                if ($index >= RichXml::MAX_URLS) {
                    throw new LocalizedException(__('The XML export could not be written within the sitemap file limits.'));
                }
                $this->publishPart($store, $directory, $path, $generation, $index + 1, $file, $locations, $created);
            }
            if ($locations !== []) {
                if (!ftruncate($first, 0) || !rewind($first)) {
                    throw new LocalizedException(__('The rich XML sitemap could not be written to storage.'));
                }
                XmlParts::index($locations, $styleName === null ? null : $this->stylesheet->instruction($styleName), $first);
                $this->validator->indexParts($first, $this->url($store, $path));
            }
            if ($styleName !== null && !$directory->isFile(dirname($path) . '/' . $styleName)) {
                $stylesheet = XmlParts::temporaryFile();
                try {
                    if (fwrite($stylesheet, $style) !== strlen($style)) {
                        throw new LocalizedException(__('The sitemap stylesheet could not be staged.'));
                    }
                    $this->replace($directory, dirname($path) . '/' . $styleName, $stylesheet);
                } finally {
                    fclose($stylesheet);
                }
            }
            // Once the index transfer starts, a remote driver could report an error after it wrote the object.
            $publishing = true;
            $this->replace($directory, $path, $first);
        } finally {
            fclose($first);
            if (!$publishing) {
                foreach ($created as $part) {
                    $this->removePart($directory, $part);
                }
            }
        }
    }

    /** @param resource $file @param list<string> $locations @param list<string> $created */
    private function publishPart(
        Store $store,
        WriteInterface $directory,
        string $path,
        string $generation,
        int $number,
        $file,
        array &$locations,
        array &$created
    ): void {
        $part = substr($path, 0, -4) . '-' . $generation . '-' . $number . '.xml';
        $locations[] = $this->url($store, $part);
        $created[] = $part;
        $this->replace($directory, $part, $file);
    }

    private function pruneParts(Store $store, WriteInterface $directory, string $indexPath): void
    {
        try {
            if (!$directory->isFile($indexPath)) {
                return;
            }
            $generations = [];
            $pattern = '~\A' . preg_quote(substr($indexPath, 0, -4), '~')
                . '-([0-9]{10}-[a-f0-9]{16})-[1-9][0-9]{0,4}\.xml\z~D';
            foreach ($directory->read(dirname($indexPath)) as $path) {
                if (preg_match($pattern, $path, $match)) {
                    $generations[$match[1]][] = $path;
                }
            }
            krsort($generations);
            // Keep the latest generation even if the stable URL now holds a single file.
            array_shift($generations);
            $cutoff = time() - self::PART_RETENTION;
            $expired = array_filter(
                $generations,
                static fn (string $name): bool => (int) substr($name, 0, 10) < $cutoff,
                ARRAY_FILTER_USE_KEY
            );
            if ($expired === []) {
                return;
            }
            $file = $this->copyPublished($directory, $indexPath);
            try {
                $active = array_fill_keys($this->validator->indexParts($file, $this->url($store, $indexPath)) ?? [], true);
            } finally {
                fclose($file);
            }
            foreach ($expired as $paths) {
                foreach ($paths as $path) {
                    if (!isset($active[basename($path)])) {
                        $this->removePart($directory, $path);
                    }
                }
            }
        } catch (\Throwable $exception) {
            $this->logger->warning('Could not prune old sitemap parts.', ['exception' => $exception]);
        }
    }

    private function removePart(WriteInterface $directory, string $path): void
    {
        try {
            if ($directory->isFile($path)) {
                $directory->delete($path);
            }
        } catch (\Throwable $exception) {
            $this->logger->warning('Could not remove sitemap part.', ['path' => $path, 'exception' => $exception]);
        }
    }

    /** @return resource */
    private function copyPublished(WriteInterface $directory, string $path)
    {
        $file = XmlParts::temporaryFile();
        try {
            $source = $directory->openFile($path, 'r');
            try {
                $bytes = 0;
                while (!$source->eof()) {
                    $chunk = $source->read(self::CHUNK_SIZE);
                    if ($chunk === '') {
                        break;
                    }
                    $bytes += strlen($chunk);
                    if ($bytes > RichXml::MAX_BYTES || fwrite($file, $chunk) !== strlen($chunk)) {
                        throw new LocalizedException(__('The published XML sitemap could not be copied for validation.'));
                    }
                }
            } finally {
                $source->close();
            }
        } catch (\Throwable $exception) {
            fclose($file);
            throw $exception;
        }

        return $file;
    }

    public static function refreshHours(string $value): int
    {
        $value = trim($value);
        return ctype_digit($value) && (int) $value <= 168 ? (int) $value : 24;
    }

    private function enabled(Store $store, int $storeId): bool
    {
        return $storeId > 0 && $store->isActive() && $this->config->enabled($storeId)
            && $this->config->flag('sitemap/xml', $storeId)
            && $this->config->flag('sitemap/xml_rich', $storeId)
            && $this->config->flag('sitemap/xml_rich_publish', $storeId);
    }

    private function directory(int $storeId): WriteInterface
    {
        if (!$this->config->flag('sitemap/xml_rich_remote', $storeId)) {
            return $this->localFilesystem->getDirectoryWrite(DirectoryList::MEDIA, DriverPool::FILE);
        }
        if (!$this->remoteStorage->isEnabled()) {
            throw new LocalizedException(__('Configure Magento Remote Storage before publishing the rich XML sitemap remotely.'));
        }
        return $this->remoteFilesystem->getDirectoryWrite(DirectoryList::MEDIA);
    }

    /** @param resource $file */
    private function replace(WriteInterface $directory, string $path, $file): void
    {
        $staging = $this->localFilesystem->getDirectoryWrite(DirectoryList::SYS_TMP, DriverPool::FILE);
        $temporary = 'sitemap-' . bin2hex(random_bytes(12)) . '.tmp';
        try {
            $target = $staging->openFile($temporary, 'w');
            try {
                rewind($file);
                while (!feof($file)) {
                    $chunk = fread($file, self::CHUNK_SIZE);
                    if ($chunk === false || ($chunk !== '' && $target->write($chunk) !== strlen($chunk))) {
                        throw new LocalizedException(__('The rich XML sitemap could not be written to storage.'));
                    }
                }
            } finally {
                $closed = $target->close();
            }
            if (!$closed || !$staging->renameFile($temporary, $path, $directory)) {
                throw new LocalizedException(__('The rich XML sitemap could not be published.'));
            }
        } finally {
            if ($staging->isFile($temporary)) {
                $staging->delete($temporary);
            }
        }
    }

    private function path(int $storeId): string
    {
        if ($storeId < 1) {
            throw new LocalizedException(__('Specify an active storefront store view.'));
        }
        return 'sitemap/kramkit/rich-' . $storeId . '.xml';
    }

    private function url(Store $store, string $path): string
    {
        return rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA, $store->isFrontUrlSecure()), '/') . '/' . $path;
    }

    private function storeBase(Store $store): string
    {
        return $store->getBaseUrl(UrlInterface::URL_TYPE_LINK, $store->isFrontUrlSecure());
    }
}
