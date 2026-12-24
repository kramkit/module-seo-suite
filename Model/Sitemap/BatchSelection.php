<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Generator;

final class BatchSelection
{
    private array $nonProductPaths = [];
    private bool $streamingAdditional = false;

    /** @param array{priority: string, changeFrequency: string} $metadata */
    public function __construct(
        public readonly int $storeId,
        private readonly array $excluded,
        private array $additional,
        private readonly array $metadata
    ) {
        $this->additional = array_diff_key($this->additional, $this->excluded);
    }

    public function includes(string $path, bool $product): bool
    {
        $key = Paths::key($path);
        if (isset($this->excluded[$key]) || isset($this->nonProductPaths[$key])) {
            return false;
        }

        unset($this->additional[$key]);
        if (!$product) {
            $this->nonProductPaths[$key] = true;
        }
        return true;
    }

    /** @return Generator<int|string, string> */
    public function additional(): Generator
    {
        // Batch reads the change frequency and priority while each standalone row is yielded.
        $this->streamingAdditional = true;
        try {
            yield from $this->additional;
        } finally {
            $this->streamingAdditional = false;
        }
    }

    /** @return array{priority: string, changeFrequency: string}|null */
    public function additionalMetadata(): ?array
    {
        return $this->streamingAdditional ? $this->metadata : null;
    }
}
