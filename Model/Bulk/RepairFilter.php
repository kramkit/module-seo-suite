<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Bulk;

use KramKit\SeoSuite\Model\Impact\Comparison;
use Magento\Framework\Exception\LocalizedException;

final class RepairFilter
{
    private array $ids = [];
    private array $targets = [];
    public readonly array $options;

    public function __construct(array $input)
    {
        $invalid = new LocalizedException(__('Check the page selection, fields and suggestion method.'));
        $options = [];
        foreach (['type' => 12, 'ids' => 16384, 'targets' => 32768, 'q' => 200, 'source' => 10, 'strategy' => 12] as $key => $max) {
            $value = $input[$key] ?? '';
            if (!is_string($value) || mb_strlen($value) > $max) {
                throw $invalid;
            }
            $options[$key] = trim($value);
        }
        $fields = $input['fields'] ?? null;
        if (!is_array($fields) || !$fields || !array_is_list($fields) || count($fields) > 3
            || !in_array($options['source'], ['stored', 'effective'], true)
            || !in_array($options['strategy'], ['name', 'identifier'], true)
            || !in_array($options['type'], ['', 'product', 'category', 'cms'], true)
            || ($options['ids'] !== '' && $options['type'] === '')) {
            throw $invalid;
        }
        foreach ($fields as $field) {
            if (!is_string($field) || !isset(Comparison::FIELDS[$field])) {
                throw $invalid;
            }
        }
        $options['fields'] = array_values(array_unique($fields));
        $this->options = $options;
        $ids = (new Selection())->parse($options['type'], $options['ids'], null)['ids'];
        $this->ids = array_fill_keys($ids, true);
        if ($options['targets'] !== '') {
            foreach (explode(',', $options['targets']) as $target) {
                $target = trim($target);
                if (!preg_match('/^(product|category|cms):([1-9][0-9]*)$/D', $target, $match)
                    || !filter_var($match[2], FILTER_VALIDATE_INT)) {
                    throw $invalid;
                }
                $this->targets[$target] = true;
            }
        }
    }

    public function matches(array $record): bool
    {
        $type = $record['entity_type'];
        $id = (int) $record['entity_id'];
        if (($this->options['type'] !== '' && $this->options['type'] !== $type)
            || ($this->ids && !isset($this->ids[$id]))
            || ($this->targets && !isset($this->targets[$type . ':' . $id]))) {
            return false;
        }
        $q = $this->options['q'];
        if ($q === '' || (string) $id === $q) {
            return true;
        }
        foreach (['name', 'meta_title', 'meta_description', 'meta_keywords', 'request_path', 'heading'] as $field) {
            if (mb_stripos((string) ($record[$field] ?? ''), $q, 0, 'UTF-8') !== false) {
                return true;
            }
        }
        return false;
    }
}
