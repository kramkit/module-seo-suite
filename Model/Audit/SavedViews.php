<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Audit;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Api\ObjectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Ui\Api\BookmarkManagementInterface;
use Magento\Ui\Api\BookmarkRepositoryInterface;
use Magento\Ui\Api\Data\BookmarkInterface;

class SavedViews
{
    private const NAMESPACE = 'kramkit_seo_metadata_grid';
    private const FILTER_KEYS = ['mode', 'type', 'issue', 'field'];

    public function __construct(
        private readonly Session $auth,
        private readonly BookmarkManagementInterface $management,
        private readonly BookmarkRepositoryInterface $repository,
        private readonly ObjectFactory $factory,
        private readonly Report $report,
        private readonly Scope $scope
    ) {
    }

    /** @return list<array{id: string, name: string, filters: array}> */
    public function all(): array
    {
        $views = [];
        foreach ($this->owned() as $bookmark) {
            try {
                $config = $bookmark->getConfig();
            } catch (\InvalidArgumentException) {
                continue;
            }
            $params = is_array($config) && is_array($config['filters'] ?? null) ? $config['filters'] : [];
            $storeId = filter_var($params['store'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($storeId === false) {
                continue;
            }

            $views[] = [
                'id' => $bookmark->getIdentifier(),
                'name' => (string) $bookmark->getTitle(),
                'filters' => $this->parameters($storeId, $params),
            ];
        }

        usort($views, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        return $views;
    }

    public function save(mixed $title, array $params): array
    {
        $title = is_string($title) ? trim($title) : '';
        if ($title === '' || !mb_check_encoding($title, 'UTF-8') || mb_strlen($title, 'UTF-8') > 255
            || preg_match('/[\x00-\x1f\x7f]/', $title)
        ) {
            throw new LocalizedException(__('Enter a name for the saved grid view.'));
        }
        $selector = $params['store'] ?? null;
        $store = is_string($selector) ? $this->scope->findGridStore($selector) : null;
        if ($store === null) {
            throw new LocalizedException(__('Select an available metadata grid scope.'));
        }
        $userId = $this->userId();
        $filters = $this->parameters((int) $store->getId(), $params);

        $bookmark = null;
        foreach ($this->owned() as $existing) {
            if ($existing->getTitle() === $title) {
                $bookmark = $existing;
                break;
            }
        }
        if ($bookmark === null) {
            $bookmark = $this->factory->create(BookmarkInterface::class, [])
                ->setUserId($userId)
                ->setNamespace(self::NAMESPACE)
                ->setIdentifier('audit-' . bin2hex(random_bytes(16)))
                ->setCurrent(false);
        }
        $bookmark->setTitle($title)->setConfig(json_encode(['filters' => $filters], JSON_THROW_ON_ERROR));
        $this->repository->save($bookmark);
        return $filters;
    }

    public function delete(mixed $id): void
    {
        if (is_string($id) && preg_match('/^audit-[a-f0-9]{32}$/D', $id)) {
            foreach ($this->owned() as $bookmark) {
                if ($bookmark->getIdentifier() === $id) {
                    $this->repository->delete($bookmark);
                    return;
                }
            }
        }
        throw new LocalizedException(__('This saved grid view is unavailable.'));
    }

    private function parameters(int $store, array $params): array
    {
        $scope = ['store' => $store];
        $filters = $this->report->filters($scope + $params);
        return $scope + array_intersect_key($filters, array_flip(self::FILTER_KEYS));
    }

    /** @return list<BookmarkInterface> */
    private function owned(): array
    {
        $userId = $this->userId();
        $bookmarks = $this->management->loadByNamespace(self::NAMESPACE)->getItems();
        return array_values(array_filter($bookmarks, static fn (BookmarkInterface $bookmark): bool =>
            (int) $bookmark->getUserId() === $userId
            && $bookmark->getNamespace() === self::NAMESPACE
            && preg_match('/^audit-[a-f0-9]{32}$/D', (string) $bookmark->getIdentifier())
        ));
    }

    private function userId(): int
    {
        $userId = (int) $this->auth->getUser()?->getId();
        if ($userId < 1) {
            throw new LocalizedException(__('Sign in to use saved grid views.'));
        }
        return $userId;
    }
}
