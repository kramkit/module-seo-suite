<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Extensions;

use Composer\InstalledVersions;
use KramKit\SeoSuite\Model\Config;
use Magento\AdminNotification\Model\Inbox;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Module\PackageInfo;
use Psr\Log\LoggerInterface;

final class Notices implements ObserverInterface
{
    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly PackageInfo $packages,
        private readonly ModuleListInterface $modules,
        private readonly ComponentRegistrar $registrar,
        private readonly Inbox $inbox,
        private readonly LockManagerInterface $locks,
        private readonly LoggerInterface $logger
    ) {
    }

    public function installed(): array
    {
        $result = [];
        foreach ($this->modules->getNames() as $module) {
            if (!str_starts_with($module, 'KramKit_')) {
                continue;
            }
            $version = (string) $this->packages->getVersion($module);
            $description = '';
            $descriptions = $this->flag('descriptions');
            $path = $this->registrar->getPath(ComponentRegistrar::MODULE, $module);
            if (($descriptions || $version === '') && $path && is_readable($path . '/composer.json')) {
                $package = json_decode((string) file_get_contents($path . '/composer.json'), true);
                $name = $package['name'] ?? '';
                if ($version === '' && is_string($name) && $name !== ''
                    && class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($name)
                ) {
                    $version = (string) InstalledVersions::getPrettyVersion($name);
                }
                if ($descriptions) {
                    $description = (string) ($package['description'] ?? '');
                }
            }
            $result[$module] = compact('version', 'description');
        }
        return $result;
    }

    public function execute(Observer $observer): void
    {
        try {
            $this->refresh();
        } catch (\Throwable $error) {
            $this->logger->warning('Extension notices could not be refreshed.', ['exception' => $error]);
        }
    }

    public function refresh(): void
    {
        if (!$this->flag('updates') && !$this->flag('offers')) {
            return;
        }
        $lock = 'kramkit_seo_notices';
        if (!$this->locks->lock($lock, 0)) {
            return;
        }
        try {
            $feed = (string) $this->config->getValue(Config::PREFIX . 'extensions/feed');
            $items = Feed::parse($feed);
            $installed = $this->installed();
            $messages = [];
            foreach ($items as $row) {
                $module = $row['module'];
                $upgrade = $row['kind'] === 'update';
                if (!$this->flag($upgrade ? 'updates' : 'offers')) {
                    continue;
                }
                if ($upgrade && !Feed::newer($installed[$module]['version'] ?? '', $row['version'])) {
                    continue;
                }
                $messages[] = [
                    'severity' => \Magento\Framework\Notification\MessageInterface::SEVERITY_NOTICE,
                    'date_added' => gmdate('Y-m-d H:i:s'),
                    'title' => $module . ($upgrade ? ' ' . $row['version'] : '') . ' — ' . $row['title'],
                    'description' => $row['description'], 'url' => $row['url'] ?? null
                ];
            }
            if ($messages) {
                $this->inbox->parse($messages);
            }
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function flag(string $key): bool
    {
        return $this->config->isSetFlag(Config::PREFIX . 'extensions/' . $key);
    }
}
