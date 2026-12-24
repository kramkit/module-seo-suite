<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Filesystem;
use Throwable;

class CsvDownload
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly FileFactory $files
    ) {
    }

    public function create(string $name, callable $write): ResponseInterface
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $directory->create('export');
        $relativePath = 'export/' . bin2hex(random_bytes(16)) . '.csv';
        try {
            $stream = $directory->openFile($relativePath, 'x');
            try {
                $write($stream);
            } finally {
                $stream->close();
            }
            return $this->files->create(
                $name,
                ['type' => 'filename', 'value' => $relativePath, 'rm' => true],
                DirectoryList::VAR_DIR,
                'text/csv; charset=UTF-8'
            );
        } catch (Throwable $failure) {
            $directory->delete($relativePath);
            throw $failure;
        }
    }
}
