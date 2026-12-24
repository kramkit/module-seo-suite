<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;

class AdminPlans
{
    public function __construct(
        private readonly Session $auth,
        private readonly Filesystem $filesystem,
        private readonly Manifest $manifest
    ) {
    }

    public function save(array $plan): string
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $folder = $this->folder();
        $directory->create($folder);
        $key = bin2hex(random_bytes(16));
        $this->manifest->save($directory->getAbsolutePath($folder . '/' . $key . '.json'), $plan);
        return $key;
    }

    public function load(mixed $key): array
    {
        if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/D', $key)) {
            throw new LocalizedException(__('The SEO template plan ID is invalid.'));
        }
        $directory = $this->filesystem->getDirectoryRead(DirectoryList::VAR_DIR);
        return $this->manifest->load($directory->getAbsolutePath($this->folder() . '/' . $key . '.json'));
    }

    private function folder(): string
    {
        $id = (int) $this->auth->getUser()?->getId();
        if ($id < 1) {
            throw new LocalizedException(__('Sign in to access SEO template plans.'));
        }
        return 'kramkit-seo/templates/admin-' . $id;
    }
}
