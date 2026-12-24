<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;

class SnapshotStorage
{
    private const VERSION = 1;

    public function __construct(private readonly Filesystem $filesystem)
    {
    }

    /** @return array{created: int, fingerprint: string, documents: array<string, string>}|null */
    public function get(int $storeId): ?array
    {
        $directory = $this->filesystem->getDirectoryRead(DirectoryList::VAR_DIR);
        $path = $this->path($storeId);
        if (!$directory->isFile($path)) {
            return null;
        }
        $snapshot = json_decode($directory->readFile($path), true);
        return ($snapshot['version'] ?? null) === self::VERSION
            && is_int($snapshot['created'] ?? null)
            && is_string($snapshot['fingerprint'] ?? null)
            && is_array($snapshot['documents'] ?? null)
            ? $snapshot : null;
    }

    /** @param array<string, string> $documents */
    public function save(int $storeId, int $created, string $fingerprint, array $documents): void
    {
        $data = json_encode([
            'version' => self::VERSION,
            'created' => $created,
            'fingerprint' => $fingerprint,
            'documents' => $documents,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $path = $this->path($storeId);
        $temporary = $path . '.' . bin2hex(random_bytes(12)) . '.tmp';
        try {
            if ($directory->writeFile($temporary, $data) !== strlen($data) || !$directory->renameFile($temporary, $path)) {
                throw new FileSystemException(__('The LLMS publication could not be written.'));
            }
        } finally {
            $this->clean($directory, $temporary);
        }
    }

    private function path(int $storeId): string
    {
        return 'kramkit_seo/llms/store-' . $storeId . '.json';
    }

    private function clean(WriteInterface $directory, string $temporary): void
    {
        if ($directory->isFile($temporary)) {
            $directory->delete($temporary);
        }
    }
}
