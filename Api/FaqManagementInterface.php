<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Api;

interface FaqManagementInterface
{
    /**
     * Filter records, returning a JSON object with rows and has_next.
     *
     * @param string $kind
     * @param int $page
     * @param string $search
     * @param string $status
     * @param int $storeId
     * @param int $group
     * @return string
     */
    public function listing(
        string $kind,
        int $page = 1,
        string $search = '',
        string $status = '',
        int $storeId = -1,
        int $group = 0
    ): string;

    /**
     * Create a new block, question or answer.
     *
     * @param string $kind
     * @param string $record
     * @return int
     */
    public function create(string $kind, string $record): int;

    /**
     * Read a FAQ block, question, or answer as JSON.
     *
     * @param string $kind
     * @param int $id
     * @return string
     */
    public function read(string $kind, int $id): string;

    /**
     * Save a FAQ record from a JSON object. Use record ID 0 to create it.
     *
     * @param string $kind
     * @param int $id
     * @param string $record
     * @return int
     */
    public function save(string $kind, int $id, string $record): int;

    /**
     * Delete a FAQ record.
     *
     * @param string $kind
     * @param int $id
     * @return bool
     */
    public function delete(string $kind, int $id): bool;
}
