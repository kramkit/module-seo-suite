<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;

class Metrics
{
    private const BOTS = ['OAI-SearchBot', 'ChatGPT-User', 'GPTBot', 'ClaudeBot', 'PerplexityBot', 'Googlebot', 'bingbot'];

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly LockManagerInterface $locks,
        private readonly LoggerInterface $logger,
        private readonly Settings $settings
    ) {
    }

    public function observe(int $storeId, Document $document, bool $head, bool $notModified, string $userAgent): void
    {
        $lock = 'kramkit_seo_llms_metrics_' . $storeId;
        $locked = false;
        try {
            $locked = $this->locks->lock($lock, 0);
            if (!$locked) {
                return;
            }
            $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
            $path = $this->path($storeId);
            $temporary = $path . '.' . bin2hex(random_bytes(12)) . '.tmp';
            $rows = $this->get($storeId);
            $date = gmdate('Y-m-d');
            $status = $notModified ? '304' : '200';
            $method = $head ? 'HEAD' : 'GET';
            $bot = $this->identify($userAgent);
            $rows[$date][$document->value][$status][$method][$bot] =
                ($rows[$date][$document->value][$status][$method][$bot] ?? 0) + 1;
            krsort($rows);
            $days = min(365, max(1, (int) ($this->settings->value('retention', $storeId) ?: 31)));
            $cutoff = gmdate('Y-m-d', time() - ($days - 1) * 86400);
            $rows = array_filter($rows, static fn ($date) => $date >= $cutoff, ARRAY_FILTER_USE_KEY);
            $data = json_encode(array_slice($rows, 0, $days, true), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
            try {
                if ($directory->writeFile($temporary, $data) !== strlen($data) || !$directory->renameFile($temporary, $path)) {
                    throw new \RuntimeException('Could not save LLMS request counters.');
                }
            } finally {
                if ($directory->isFile($temporary)) {
                    $directory->delete($temporary);
                }
            }
        } catch (\Throwable $error) {
            $this->logger->warning('Could not record LLMS request counters.', ['exception' => $error]);
        } finally {
            if ($locked) {
                try {
                    $this->locks->unlock($lock);
                } catch (\Throwable $error) {
                    $this->logger->warning('Could not release the LLMS request counter lock.', ['exception' => $error]);
                }
            }
        }
    }

    public function get(int $storeId): array
    {
        $directory = $this->filesystem->getDirectoryRead(DirectoryList::VAR_DIR);
        $path = $this->path($storeId);
        if (!$directory->isFile($path)) {
            return [];
        }
        $metrics = json_decode($directory->readFile($path), true);
        return is_array($metrics) ? $metrics : [];
    }

    private function identify(string $userAgent): string
    {
        $userAgent = substr($userAgent, 0, 512);
        foreach (self::BOTS as $bot) {
            if (stripos($userAgent, $bot) !== false) {
                return $bot;
            }
        }
        return 'Other';
    }

    private function path(int $storeId): string
    {
        return 'kramkit_seo/llms/metrics-' . $storeId . '.json';
    }
}
