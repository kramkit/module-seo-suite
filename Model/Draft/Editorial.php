<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Draft;

use KramKit\SeoSuite\Model\Config;
use Magento\Framework\Exception\LocalizedException;
use stdClass;

final class Editorial
{
    public const OPERATIONS = ['generate', 'improve'];
    public const GUIDANCE_MAX = 2500;
    public const VARIANTS_MAX = 5;

    private const PATH = 'draft/editorial';
    private const TYPES = ['product', 'category'];
    private const SETTINGS = ['guidance', 'max_length', 'variants'];

    public static function supports(string $type, string $field): bool
    {
        return in_array($type, self::TYPES, true) && isset(Prompt::LENGTHS[$field])
            && ($field !== 'short_description' || $type === 'product');
    }

    /** @return array{guidance: string, max_length: int, variants: int} */
    public function settings(Config $config, int $store, string $type, string $operation, string $field): array
    {
        if (!self::supports($type, $field) || !in_array($operation, self::OPERATIONS, true)) {
            throw new LocalizedException(__('Choose a supported draft entity, operation and field.'));
        }

        $rules = self::parse($config->value(self::PATH, $store));
        return ($rules[$type][$operation][$field] ?? []) + [
            'guidance' => $config->value('draft/guidance', $store),
            'max_length' => Prompt::LENGTHS[$field],
            'variants' => min(self::VARIANTS_MAX, max(1, (int) $config->value('draft/variants', $store))),
        ];
    }

    /** @return array<string, array<string, array<string, array<string, int|string>>>> */
    public static function parse(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }
        if (strlen($value) > 65535) {
            throw new LocalizedException(__('Editorial settings must fit in 65,535 bytes.'));
        }

        try {
            $data = json_decode($value, false, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new LocalizedException(__('Enter valid JSON for the editorial settings.'));
        }

        $rules = [];
        foreach (self::object($data, self::TYPES, 'editorial') as $type => $operations) {
            foreach (self::object($operations, self::OPERATIONS, $type) as $operation => $fields) {
                $path = $type . '.' . $operation;
                $supported = array_keys(array_filter(
                    Prompt::LENGTHS,
                    static fn (string $field): bool => self::supports($type, $field),
                    ARRAY_FILTER_USE_KEY
                ));
                foreach (self::object($fields, $supported, $path) as $field => $settings) {
                    $rules[$type][$operation][$field] = self::fieldSettings($settings, $path . '.' . $field, $field);
                }
            }
        }
        return $rules;
    }

    private static function object(mixed $value, array $keys, string $path): array
    {
        if (!$value instanceof stdClass || array_diff(array_keys(get_object_vars($value)), $keys)) {
            throw new LocalizedException(__('Enter a JSON object with supported keys at %1.', $path));
        }
        return get_object_vars($value);
    }

    private static function fieldSettings(mixed $data, string $path, string $field): array
    {
        $settings = self::object($data, self::SETTINGS, $path);
        if (array_key_exists('guidance', $settings)) {
            $guidance = $settings['guidance'];
            if (!is_string($guidance) || mb_strlen($guidance, 'UTF-8') > self::GUIDANCE_MAX) {
                throw new LocalizedException(
                    __('Enter guidance of up to %1 characters at %2.', self::GUIDANCE_MAX, $path)
                );
            }
        }
        self::validateNumber($settings, 'max_length', Prompt::LENGTHS[$field], $path);
        self::validateNumber($settings, 'variants', self::VARIANTS_MAX, $path);

        return $settings;
    }

    private static function validateNumber(array $settings, string $key, int $maximum, string $path): void
    {
        if (!array_key_exists($key, $settings)) {
            return;
        }
        $number = $settings[$key];
        if (!is_int($number) || $number < 1 || $number > $maximum) {
            throw new LocalizedException(__('Enter a whole number from 1 to %1 at %2.', $maximum, $path . '.' . $key));
        }
    }
}
