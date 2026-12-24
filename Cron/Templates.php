<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Cron;

use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Bulk\FailureNotification;
use KramKit\SeoSuite\Model\Bulk\Job;
use KramKit\SeoSuite\Model\Bulk\Manifest;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;
use Throwable;

class Templates
{
    public function __construct(
        private readonly Scope $scope,
        private readonly Job $job,
        private readonly Manifest $manifest,
        private readonly Filesystem $filesystem,
        private readonly LockManagerInterface $lock,
        private readonly LoggerInterface $logger,
        private readonly FailureNotification $notification
    ) {
    }

    public function execute(): void
    {
        foreach ($this->scope->active() as $store) {
            if (!$store instanceof Store) {
                continue;
            }

            $enabled = false;
            $notify = false;
            try {
                $enabled = $this->job->scheduledEnabled($store);
                if ($enabled) {
                    $notify = !$this->runOnce($store);
                }
            } catch (Throwable $exception) {
                $notify = $enabled;
                $this->logger->error('Scheduled SEO template update failed.', [
                    'store_id' => $store->getId(),
                    'exception' => $exception,
                ]);
            }
            if ($notify) {
                $this->notification->send($store);
            }
        }
    }

    private function runOnce(Store $store): bool
    {
        $mutex = 'kramkit_seo_cron_templates_' . $store->getId();
        if (!$this->lock->lock($mutex, 0)) {
            return true;
        }
        try {
            return $this->run($store);
        } finally {
            $this->lock->unlock($mutex);
        }
    }

    private function run(Store $store): bool
    {
        $result = $this->job->preview($store, null, [], null, false, true);
        $plan = $result['plan'];
        if ($plan['rows'] === []) {
            return true;
        }

        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $directory->create('kramkit-seo/templates');
        $path = $directory->getAbsolutePath(sprintf(
            'kramkit-seo/templates/%d-%s-%s.json',
            $store->getId(),
            gmdate('Ymd-His'),
            bin2hex(random_bytes(8))
        ));
        $this->manifest->save($path, $plan);
        $applied = $this->job->apply($store, $plan);
        $this->logger->info('Scheduled SEO template update finished.', [
            'store_id' => $store->getId(),
            'restore_plan' => $path,
            'changed' => $applied['changed'],
            'more_changes' => $result['more'],
            'cache_refreshed' => $applied['refreshed'],
        ]);

        return $applied['refreshed'];
    }
}
