<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Url;

use KramKit\SeoSuite\Model\Link\StorePath;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;

final class CatalogRoute implements ResetAfterRequestInterface
{
    /** @var array<string, array{type: string, options: list<string>}|null> */
    private array $filters = [];
    /** @var array<int, array<string, UrlRewrite|null>> */
    private array $matches = [];

    public function __construct(
        private readonly UrlFinderInterface $rewrites,
        private readonly ProductAttributeRepositoryInterface $attributes,
        private readonly StorePath $paths
    ) {
    }

    public function lookup(string $path, int $storeId): ?UrlRewrite
    {
        if ($path === '/' || !$this->paths->isPublic($path)) {
            return null;
        }
        if (!array_key_exists($path, $this->matches[$storeId] ?? [])) {
            $this->matches[$storeId][$path] = $this->rewrites->findOneByData([
                'request_path' => substr($path, 1),
                'store_id' => $storeId,
            ]);
        }
        return $this->matches[$storeId][$path];
    }

    public function isCategory(?UrlRewrite $rewrite): bool
    {
        return $rewrite !== null && $rewrite->getEntityType() === 'category' && (int) $rewrite->getRedirectType() === 0
            && preg_match('~\Acatalog/category/view/id/[1-9][0-9]*\z~D', (string) $rewrite->getTargetPath()) === 1;
    }

    public function validFilter(string $code, string $value): bool
    {
        if (!array_key_exists($code, $this->filters)) {
            $this->filters[$code] = $this->filter($code);
        }
        $filter = $this->filters[$code];
        if ($filter === null) {
            return false;
        }

        if ($filter['type'] !== 'price') {
            return in_array($value, $filter['options'], true);
        }

        if (preg_match('~\A([0-9]{0,8}(?:\.[0-9]{1,4})?)-([0-9]{0,8}(?:\.[0-9]{1,4})?)\z~D', $value, $match) !== 1) {
            return false;
        }
        return ($match[1] !== '' || $match[2] !== '')
            && ($match[2] === '' || (float) $match[2] >= (float) $match[1]);
    }

    public function _resetState(): void
    {
        $this->filters = [];
        $this->matches = [];
    }

    /** @return array{type: string, options: list<string>}|null */
    private function filter(string $code): ?array
    {
        try {
            $attribute = $this->attributes->get($code);
            $type = (string) $attribute->getFrontendInput();
            if (!(int) $attribute->getIsFilterable() || !in_array($type, ['select', 'multiselect', 'boolean', 'price'], true)) {
                return null;
            }
            return [
                'type' => $type,
                'options' => $type === 'price' ? [] : array_values(array_map(
                    static fn ($option): string => (string) $option->getValue(),
                    $attribute->getOptions()
                )),
            ];
        } catch (NoSuchEntityException) {
            return null;
        }
    }
}
