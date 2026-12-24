<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use Magento\Framework\App\Request\DataPersistorInterface;

/** Keeps a failed edit in the administrator's session until that record is reopened. */
final class FormData
{
    private const KEY = 'kramkit_seo_faq_failed_form';
    private const MAX_BYTES = 262144;
    private const MAX_FIELD_BYTES = 65536;

    public static function scope(mixed $value): int|string
    {
        $scope = is_string($value) || is_int($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 4294967295]])
            : false;
        return $scope === false ? '' : $scope;
    }

    public static function remember(DataPersistorInterface $session, string $kind, int $id, array $input): void
    {
        $session->clear(self::KEY);
        $data = self::bounded($input);
        if ($data !== null) {
            $session->set(self::KEY, ['kind' => $kind, 'id' => $id, 'values' => $data]);
        }
    }

    public static function forget(DataPersistorInterface $session): void
    {
        $session->clear(self::KEY);
    }

    public static function recover(DataPersistorInterface $session, string $kind, int $id): ?array
    {
        $data = $session->get(self::KEY);
        if (!is_array($data) || ($data['kind'] ?? null) !== $kind || ($data['id'] ?? null) !== $id) {
            return null;
        }
        $session->clear(self::KEY);
        return is_array($data['values'] ?? null) ? self::bounded($data['values']) : null;
    }

    public static function bounded(array $input): ?array
    {
        $data = [];
        $bytes = 0;
        foreach (['content', 'store_id', 'sort_order', 'status', 'items', 'targets'] as $key) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $value = $input[$key];
            if (
                !is_string($value) || !mb_check_encoding($value, 'UTF-8')
                || strlen($value) > self::MAX_FIELD_BYTES
            ) {
                return null;
            }
            $data[$key] = $value;
            $bytes += strlen($value);
        }
        $complete = isset($input['view_count']) && is_array($input['localized'] ?? null)
            && (string) count($input['localized']) === $input['view_count'];
        foreach (['is_active', 'on_landing'] as $key) {
            if ($complete || array_key_exists($key, $input)) {
                $data[$key] = ($input[$key] ?? '') === '1' ? '1' : '0';
            }
        }
        $localized = $input['localized'] ?? [];
        if (!is_array($localized) || count($localized) > 500) {
            return null;
        }
        $data['localized'] = [];
        foreach ($localized as $view => $text) {
            $store = filter_var($view, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 4294967295],
            ]);
            if (
                $store === false || !is_string($text) || !mb_check_encoding($text, 'UTF-8')
                || strlen($text) > self::MAX_FIELD_BYTES
            ) {
                return null;
            }
            $data['localized'][$store] = $text;
            $bytes += strlen($text);
        }
        return $bytes <= self::MAX_BYTES ? $data : null;
    }
}
