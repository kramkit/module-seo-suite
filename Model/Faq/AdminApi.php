<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use KramKit\SeoSuite\Api\FaqManagementInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

class AdminApi implements FaqManagementInterface
{
    public function __construct(private readonly Management $management)
    {
    }

    public function listing(
        string $kind,
        int $page = 1,
        string $search = '',
        string $status = '',
        int $storeId = -1,
        int $group = 0
    ): string {
        $kind = $this->kind($kind);
        $states = $kind === 'group' ? ['active', 'inactive'] : Fields::STATUSES;
        if ($page < 1 || $page > 10000 || mb_strlen($search) > 255 || $group < 0 || $storeId < -1
            || ($status !== '' && !in_array($status, $states, true))) {
            throw new LocalizedException(__('Invalid FAQ search parameters.'));
        }
        return json_encode($this->management->listing(
            $kind, $status, $storeId === -1 ? null : $storeId, trim($search), $group, $page
        ), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function create(string $kind, string $record): int
    {
        return $this->save($kind, 0, $record);
    }

    public function read(string $kind, int $id): string
    {
        $record = $this->management->find($this->kind($kind), Fields::id($id));
        if ($record === false) {
            throw new NoSuchEntityException(__('This FAQ record no longer exists.'));
        }
        return json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function save(string $kind, int $id, string $record): int
    {
        try {
            $data = json_decode($record, false, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new LocalizedException(__('Enter a valid FAQ record JSON object.'));
        }
        if (!$data instanceof \stdClass) {
            throw new LocalizedException(__('Enter a valid FAQ record JSON object.'));
        }

        $fields = (array) $data;
        if (($fields['translations'] ?? null) instanceof \stdClass) {
            $fields['translations'] = json_encode($fields['translations'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        foreach (['is_active', 'on_landing'] as $flag) {
            if (is_bool($fields[$flag] ?? null) || is_int($fields[$flag] ?? null)) {
                $fields[$flag] = (string) (int) $fields[$flag];
            }
        }

        return $this->management->save($this->kind($kind), Fields::id($id, true), $fields);
    }

    public function delete(string $kind, int $id): bool
    {
        $this->management->delete($this->kind($kind), Fields::id($id));
        return true;
    }

    private function kind(string $kind): string
    {
        if ($kind !== Management::kind($kind)) {
            throw new LocalizedException(__('Choose a FAQ block, question, or answer.'));
        }
        return $kind;
    }
}
