<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Config;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Page\ProductConditions;
use KramKit\SeoSuite\Model\Page\Rules;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

class Backend extends Value
{
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly Rules $rules,
        private readonly Text $text,
        private readonly ProductConditions $conditions,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    public function beforeSave(): static
    {
        $key = substr((string) $this->getPath(), strlen(Config::PREFIX));
        $value = $this->getValue() ?? '';
        $error = new LocalizedException(__('Invalid SEO setting "%1".', $key));
        if (!is_scalar($value) || strlen((string) $value) > 65535) {
            throw $error;
        }
        $value = trim((string) $value);
        if (preg_match('~^(product|category|filtered|cms|home)/~', $key)) {
            $this->text->validate($value);
        } elseif ($key === 'general/rules') {
            $this->conditions->validate($this->rules->parse($value, true));
        } elseif ($key === 'languages/groups') {
            $this->rules->groups($value);
        } elseif ($key === 'languages/stores') {
            foreach (Rules::decode($value, false) as $lang => $store) {
                if (
                    !preg_match('/^(?:[a-z]{2,3}(?:-[A-Z][a-z]{3})?(?:-[A-Z]{2})?|x-default)$/D', (string) $lang)
                    || !is_string($store) || !preg_match('/^[a-z][a-z0-9_]*$/iD', $store)
                ) {
                    throw $error;
                }
            }
        } elseif ($key === 'indexing/patterns') {
            foreach (Rules::decode($value, false) as $path => $directive) {
                if (
                    !is_string($path) || !str_starts_with($path, '/')
                    || !in_array($directive, ['INDEX,FOLLOW', 'NOINDEX,FOLLOW', 'NOINDEX,NOFOLLOW', 'INDEX,NOFOLLOW'], true)
                ) {
                    throw $error;
                }
            }
        } elseif (in_array($key, ['general/title_limit', 'general/description_limit', 'indexing/threshold'], true)) {
            if (!ctype_digit($value) || (int) $value > 8192) {
                throw $error;
            }
        } elseif (in_array($key, ['markup/organization','markup/shipping','markup/returns'], true)) {
            Rules::decode($value, false);
        } elseif ($key === 'markup/measurement') {
            foreach (Rules::decode($value, false) as $property => $unit) {
                if (
                    !in_array($property, ['weight', 'height', 'width', 'depth'], true)
                    || !is_string($unit) || !preg_match('/^[A-Z0-9]{2,3}$/D', $unit)
                ) {
                    throw $error;
                }
            }
        } elseif ($key === 'markup/attributes') {
            foreach (Rules::decode($value, false) as $property => $code) {
                if (
                    !is_string($code) || !preg_match('/^[a-z][a-z0-9_]*$/D', $code)
                    || !preg_match('/^[a-z][a-zA-Z0-9]*$/D', (string) $property)
                ) {
                    throw $error;
                }
            }
        } elseif ($key === 'markup/faq') {
            foreach (Rules::decode($value, false) as $path => $questions) {
                if (!is_string($path) || !is_array($questions) || !Rules::validUrl($path, false, true)) {
                    throw $error;
                }
                foreach ($questions as $q => $a) {
                    if (!is_string($q) || !is_string($a) || !trim($q) || !trim($a)) {
                        throw $error;
                    }
                }
            }
        } elseif ($key === 'markup/image') {
            if ($value !== '' && !Rules::validUrl($value, true, false)) {
                throw $error;
            }
        } elseif (
            !in_array($key, ['markup/seller', 'markup/handle', 'indexing/target_store'], true)
            && !in_array($value, ['0','1'], true)
        ) {
            throw $error;
        }
        $this->setValue($value);
        return parent::beforeSave();
    }
}
