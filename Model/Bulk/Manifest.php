<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use Magento\Framework\Exception\LocalizedException;

class Manifest
{
    public const MAX_ROWS = 1000;
    private const LEGACY_VERSION = 1;
    private const GALLERY_VERSION = 2;
    private const MAX_BYTES = 32 * 1024 * 1024;

    public function create(int $id, string $code, string $baseUrl, array $rows): array
    {
        $version = self::LEGACY_VERSION;
        foreach ($rows as $row) {
            if (!empty($row['gallery'])) {
                $version = self::GALLERY_VERSION;
                break;
            }
        }
        return [
            'version' => $version,
            'created_at' => gmdate(DATE_ATOM),
            'store_id' => $id,
            'store_code' => $code,
            'base_url' => $baseUrl,
            'rows' => $rows,
        ];
    }

    public function save(string $path, array $plan): void
    {
        $this->validate($plan);
        $json = json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (strlen($json) > self::MAX_BYTES) {
            throw new LocalizedException(__('This template plan is too large.'));
        }

        $mask = umask(0077);
        try {
            $file = @fopen($path, 'x');
        } finally {
            umask($mask);
        }
        if ($file === false) {
            throw new LocalizedException(__('Create the plan at a new writable file path.'));
        }
        try {
            $complete = fwrite($file, $json . "\n") === strlen($json) + 1;
        } finally {
            fclose($file);
        }
        if (!$complete) {
            unlink($path);
            throw new LocalizedException(__('Could not finish writing the template plan.'));
        }
    }

    public function load(string $path): array
    {
        $json = is_file($path) ? @file_get_contents($path, false, null, 0, self::MAX_BYTES + 2) : false;
        if ($json === false || strlen($json) > self::MAX_BYTES + 1) {
            throw new LocalizedException(__('Read the template plan from an existing plan file.'));
        }
        try {
            $plan = json_decode($json, true, 10, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new LocalizedException(__('The template plan is invalid.'));
        }
        if (!is_array($plan)) {
            throw new LocalizedException(__('The template plan is invalid.'));
        }
        $this->validate($plan);

        return $plan;
    }

    public function validate(array $plan): void
    {
        $invalid = new LocalizedException(__('The template plan is invalid.'));
        if (
            !in_array($plan['version'] ?? null, [self::LEGACY_VERSION, self::GALLERY_VERSION], true)
            || !is_int($plan['store_id'] ?? null) || $plan['store_id'] < 1
            || !is_string($plan['store_code'] ?? null) || !is_string($plan['base_url'] ?? null)
            || !is_array($plan['rows'] ?? null) || !array_is_list($plan['rows'])
            || count($plan['rows']) > self::MAX_ROWS
        ) {
            throw $invalid;
        }
        $ids = [];
        foreach ($plan['rows'] as $row) {
            if (
                !is_array($row) || !in_array($row['type'] ?? null, Fields::TYPES, true)
                || !is_int($row['id'] ?? null) || $row['id'] < 1
                || !is_bool($row['shared'] ?? null)
                || ($row['shared'] && (!in_array($row['type'], ['cms', 'home'], true) || isset($row['after']['url_key'])))
                || !is_array($row['before'] ?? null) || !is_array($row['after'] ?? null)
                || ($row['before'] === [] && empty($row['gallery']))
                || array_keys($row['before']) !== array_keys($row['after'])
                || array_diff(array_keys($row['before']), Fields::KEYS)
                || (isset($row['after']['alt']) && (!is_int($row['image_id'] ?? null) || $row['image_id'] < 1))
            ) {
                throw $invalid;
            }
            if (array_key_exists('gallery', $row) && (
                $plan['version'] !== self::GALLERY_VERSION || $row['type'] !== 'product'
                || !$this->validGallery($row['gallery'], $row['image_id'] ?? null)
            )) {
                throw $invalid;
            }
            $key = ($row['type'] === 'home' ? 'cms' : $row['type']) . ':' . $row['id'];
            if (isset($ids[$key])) {
                throw $invalid;
            }
            $ids[$key] = true;
            foreach ($row['before'] as $field => $snapshot) {
                if (
                    !is_array($snapshot) || !array_key_exists('value', $snapshot)
                    || ($snapshot['value'] !== null && !is_string($snapshot['value']))
                    || !is_bool($snapshot['local'] ?? null)
                    || !is_string($row['after'][$field]) || $row['after'][$field] === ''
                ) {
                    throw $invalid;
                }
            }
        }
    }

    private function validGallery(mixed $gallery, mixed $baseId): bool
    {
        if (!is_array($gallery) || !array_is_list($gallery) || $gallery === []) {
            return false;
        }
        $ids = $files = [];
        foreach ($gallery as $image) {
            if (!is_array($image) || !is_int($image['id'] ?? null) || $image['id'] < 1 || $image['id'] === $baseId
                || isset($ids[$image['id']]) || !is_string($image['file'] ?? null) || $image['file'] === ''
                || !mb_check_encoding($image['file'], 'UTF-8') || mb_strlen($image['file'], 'UTF-8') > 255
                || preg_match('/[\x00-\x1f\x7f]/', $image['file']) || isset($files[$image['file']])
                || !is_int($image['position'] ?? null) || !is_array($image['roles'] ?? null)
                || !array_is_list($image['roles'])
                || array_filter($image['roles'], static fn (mixed $role): bool =>
                    !in_array($role, ['image', 'small_image', 'thumbnail', 'swatch_image'], true))
                || count($image['roles']) !== count(array_unique($image['roles']))
                || !is_array($image['before'] ?? null) || !array_key_exists('value', $image['before'])
                || !is_bool($image['before']['local'] ?? null)
                || ($image['before']['value'] === null ? $image['before']['local'] : !$this->validLabel($image['before']['value']))
                || !$this->validLabel($image['after'] ?? null) || $image['after'] === ''
            ) {
                return false;
            }
            $ids[$image['id']] = true;
            $files[$image['file']] = true;
        }
        return true;
    }

    private function validLabel(mixed $label): bool
    {
        return is_string($label) && mb_check_encoding($label, 'UTF-8') && mb_strlen($label, 'UTF-8') <= 255;
    }
}
