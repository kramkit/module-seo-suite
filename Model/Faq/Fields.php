<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use KramKit\SeoSuite\Model\Page\Rules;
use Magento\Framework\Exception\LocalizedException;

final class Fields
{
    public const KINDS = ['question', 'answer'];
    public const TYPES = ['product', 'category', 'cms'];
    public const STATUSES = ['inactive', 'active', 'pending', 'rejected'];

    public static function id(mixed $value, bool $optional = false): int
    {
        if ($optional && ($value === null || $value === '' || $value === 0 || $value === '0')) {
            return 0;
        }
        $result = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 4294967295],
        ]) : false;
        if ($result === false) {
            throw new LocalizedException(__('Enter a valid FAQ record or entity ID.'));
        }
        return $result;
    }

    public static function position(mixed $value): int
    {
        $result = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 65535],
        ]) : false;
        if ($result === false) {
            throw new LocalizedException(__('Enter a FAQ sort order between 0 and 65535.'));
        }
        return $result;
    }

    public static function plain(mixed $value, int $limit): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new LocalizedException(__('Enter valid FAQ text.'));
        }

        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        if ($value === '' || mb_strlen($value, 'UTF-8') > $limit
            || preg_match('/[\x00-\x08\x0b-\x1f\x7f]/', $value)
        ) {
            throw new LocalizedException(__('Enter FAQ text of up to %1 characters.', $limit));
        }

        return $value;
    }

    public static function path(string $value): string
    {
        $value = trim($value);
        $path = $value === '/' ? '/' : rtrim($value, '/');
        if (!Rules::validUrl($path, false, true) || strlen($path) > 255
            || str_starts_with(rawurldecode($value), '//')
        ) {
            throw new LocalizedException(__('Enter an exact storefront path beginning with /.'));
        }
        return $path;
    }

    /** @return list<array{target_type:string, target_value:string}> */
    public static function targets(string $text): array
    {
        $result = [];
        foreach (self::lines($text) as $line) {
            $parts = array_map('trim', explode(':', $line, 2));
            if (count($parts) !== 2 || !in_array($parts[0], [...self::TYPES, 'path'], true)) {
                throw new LocalizedException(__('Use product:ID, category:ID, cms:ID, or path:/path for FAQ assignments.'));
            }
            [$type, $target] = $parts;
            $value = $type === 'path' ? self::path($target) : (string) self::id($target);
            $result[$type . ':' . $value] = ['target_type' => $type, 'target_value' => $value];
        }
        return array_values($result);
    }

    /** @return list<array{question_id:int, answer_id:int, sort_order:int, is_active:int}> */
    public static function items(string $text): array
    {
        $result = [];
        foreach (self::lines($text) as $line) {
            $parts = array_map('trim', explode(':', $line));
            if (count($parts) < 2 || count($parts) > 4 || !in_array($parts[3] ?? '1', ['0', '1'], true)) {
                throw new LocalizedException(__('Use question ID:answer ID:sort order:active for FAQ block items.'));
            }
            $question = self::id($parts[0]);
            $answer = self::id($parts[1]);
            $result[$question . ':' . $answer] = [
                'question_id' => $question, 'answer_id' => $answer,
                'sort_order' => self::position($parts[2] ?? '0'), 'is_active' => (int) ($parts[3] ?? '1'),
            ];
        }
        return array_values($result);
    }

    /** The trailing count detects incomplete form submissions before translation replacement. */
    public static function fromForm(mixed $rows, mixed $count): string
    {
        if (!is_array($rows) || !is_string($count) || (string) count($rows) !== $count) {
            throw new LocalizedException(__('Incomplete translations. Reload the form and try again.'));
        }
        $values = [];
        foreach ($rows as $id => $text) {
            $view = self::id($id);
            if (!is_string($text)) {
                throw new LocalizedException(__('Incomplete translations. Reload the form and try again.'));
            }
            if (trim($text) !== '') {
                $values[$view] = $text;
            }
        }
        return json_encode((object) $values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /** @return array<int, string> */
    public static function translations(string $text, int $limit): array
    {
        if (trim($text) === '') {
            return [];
        }
        $data = json_decode($text, false, 4);
        if (!$data instanceof \stdClass) {
            throw new LocalizedException(__('Enter translations as a JSON object keyed by store view ID.'));
        }
        $result = [];
        foreach ((array) $data as $store => $value) {
            $result[self::id($store)] = self::plain($value, $limit);
        }
        return $result;
    }

    /** @return list<string> */
    private static function lines(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', $value) ?: []), 'strlen'));
    }
}
