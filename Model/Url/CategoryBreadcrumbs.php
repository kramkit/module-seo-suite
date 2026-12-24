<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Url;

use KramKit\SeoSuite\Model\Config;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

final class CategoryBreadcrumbs
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $stores,
        private readonly CategoryRepositoryInterface $categories
    ) {
    }

    /** @return array<int, int> */
    public static function parsePriorities(string $text): array
    {
        $priorities = [];
        if (strlen($text) > 32768) {
            throw new \InvalidArgumentException('Category priorities exceed the supported size.');
        }
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $fields = array_map('trim', explode('|', $line));
            if (count($fields) !== 2 || !ctype_digit($fields[0]) || !ctype_digit($fields[1])) {
                throw new \InvalidArgumentException('A category priority needs an ID and a whole number.');
            }

            [$id, $priority] = array_map('intval', $fields);
            if ($id <= 0 || $id > 4294967295 || $priority > 100 || isset($priorities[$id])) {
                throw new \InvalidArgumentException('Give each category a unique ID and a priority from 0 to 100.');
            }
            $priorities[$id] = $priority;
        }
        return $priorities;
    }

    /** @return array<string, array{label: string, link?: string}>|null */
    public function trail(Product $product, ?int $currentCategoryId = null): ?array
    {
        $store = $this->stores->getStore();
        $storeId = (int) $store->getId();
        if ($storeId <= 0 || !$this->config->enabled($storeId) || !$this->config->flag('urls/breadcrumbs', $storeId)) {
            return null;
        }

        try {
            $priorities = self::parsePriorities($this->config->value('urls/breadcrumb_priority', $storeId));
        } catch (\InvalidArgumentException) {
            return null;
        }

        $mode = $this->config->value('urls/breadcrumb_mode', $storeId) ?: 'native';
        if (!in_array($mode, ['native', 'shortest', 'longest'], true) || ($mode === 'native' && $priorities === [])) {
            return null;
        }

        $candidates = [];
        $root = (int) $store->getRootCategoryId();
        foreach (array_unique(array_map('intval', $product->getCategoryIds())) as $id) {
            if ($id === $root || ($mode === 'native' && empty($priorities[$id]))) {
                continue;
            }

            try {
                $category = $this->categories->get($id, $storeId);
                $path = array_map('intval', explode('/', (string) $category->getPath()));
                $rootIndex = array_search($root, $path, true);
                if (!$category->getIsActive() || $rootIndex === false) {
                    continue;
                }

                $trail = array_slice($path, $rootIndex + 1);
                $candidates[] = ['id' => $id, 'priority' => $priorities[$id] ?? 0, 'trail' => $trail];
            } catch (NoSuchEntityException) {
                continue;
            }
        }

        usort($candidates, static function (array $first, array $second) use ($mode, $currentCategoryId): int {
            $priority = $second['priority'] <=> $first['priority'];
            $depth = count($first['trail']) <=> count($second['trail']);
            $current = ($second['id'] === $currentCategoryId) <=> ($first['id'] === $currentCategoryId);
            return $priority ?: match ($mode) {
                'shortest' => $depth ?: $current ?: ($first['id'] <=> $second['id']),
                'longest' => -$depth ?: $current ?: ($first['id'] <=> $second['id']),
                default => $current ?: ($first['id'] <=> $second['id']),
            };
        });

        foreach ($candidates as $candidate) {
            $path = $this->crumbs($candidate['trail'], $storeId);
            if ($path !== []) {
                $path['product'] = ['label' => (string) $product->getName()];
                return $path;
            }
        }
        return null;
    }

    /**
     * @param list<int> $ids
     * @return array<string, array{label: string, link: string}>
     */
    private function crumbs(array $ids, int $storeId): array
    {
        $crumbs = [];
        foreach ($ids as $id) {
            try {
                $category = $this->categories->get($id, $storeId);
            } catch (NoSuchEntityException) {
                return [];
            }

            if (!$category->getIsActive() || !$category->getName()) {
                return [];
            }
            $crumbs['category' . $id] = ['label' => (string) $category->getName(), 'link' => (string) $category->getUrl()];
        }
        return $crumbs;
    }
}
