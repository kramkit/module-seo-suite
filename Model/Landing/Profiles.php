<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Landing;

use JsonException;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filter\TranslitUrl;
use Magento\Store\Model\Store;

class Profiles
{
    public const MAX_BYTES = 262144;

    private const TEMPLATES = ['title', 'url_key', 'h1', 'meta_title', 'meta_description', 'meta_keywords'];
    private const TYPES = ['brand', 'landing'];

    public function __construct(
        private readonly Text $text,
        private readonly TranslitUrl $slug,
        private readonly Escaper $escaper
    ) {
    }

    public function parse(string $json): array
    {
        if (trim($json) === '') {
            return [];
        }
        if (strlen($json) > self::MAX_BYTES) {
            throw new LocalizedException(__('Landing profiles are limited to 256 KiB of JSON.'));
        }
        try {
            $rows = json_decode($json, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new LocalizedException(__('Enter valid JSON for the landing profiles.'));
        }
        if (!is_array($rows) || count($rows) > 100) {
            throw new LocalizedException(__('Provide a JSON list containing up to 100 landing profiles.'));
        }

        $profiles = [];
        foreach ($rows as $row) {
            if (!$row instanceof \stdClass) {
                throw new LocalizedException(__('Each landing profile must be a JSON object.'));
            }
            $profile = (array) $row;
            $type = $profile['type'] ?? '';
            $id = $profile['key'] ?? '';
            if (!in_array($type, self::TYPES, true) || !is_string($id)
                || !preg_match('/\A[a-z0-9]{1,32}(?:-[a-z0-9]{1,32})*\z/', $id) || strlen($id) > 64
            ) {
                throw new LocalizedException(__('Use type brand or landing and a stable lowercase key up to 64 characters.'));
            }
            $identity = $type . ':' . $id;
            if (isset($profiles[$identity])) {
                throw new LocalizedException(__('The landing profile %1 is listed more than once.', $identity));
            }
            $this->validate($profile, $identity);
            $profiles[$identity] = $profile;
        }
        return $profiles;
    }

    public function render(array $profile, Store $store): array
    {
        $data = [
            'id' => $profile['key'],
            'name' => $profile['name'],
            'store' => $store->getName(),
            'website' => $store->getWebsite()->getName(),
        ];
        $title = $this->text->render($profile['title'], $data, 255);
        $rendered = $this->text->render($profile['url_key'], $data);
        $segments = explode('/', $rendered);
        $identifier = implode('/', array_map($this->slug->filter(...), $segments));
        if ($title === '' || strlen($identifier) > 100 || strlen($identifier) < 2
            || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*(?:\/[a-z0-9]+(?:-[a-z0-9]+)*)*\z/', $identifier)
            || ctype_digit($identifier)
        ) {
            throw new LocalizedException(__('The landing profile %1 needs a title and a valid URL key.', $profile['key']));
        }
        $data['path'] = $identifier;
        $data['url_key'] = $identifier;

        $sections = [];
        foreach ($profile['sections'] ?? [] as $section) {
            $heading = $this->text->render($section->heading ?? '', $data, 255);
            $body = $this->text->render($section->text, $data);
            if ($heading !== '' || $body !== '') {
                $sections[] = ['heading' => $heading, 'text' => $body];
            }
        }
        $content = '';
        foreach ($sections as $section) {
            $content .= '<section class="kramkit-seo-profile-section">';
            if ($section['heading'] !== '') {
                $content .= '<h2>' . $this->escaper->escapeHtml($section['heading']) . '</h2>';
            }
            if ($section['text'] !== '') {
                $content .= '<p>' . $this->escaper->escapeHtml($section['text']) . '</p>';
            }
            $content .= '</section>';
        }

        return [
            'identifier' => $identifier,
            'title' => $title,
            'content_heading' => $this->text->render($profile['h1'] ?? $profile['title'], $data, 255),
            'meta_title' => $this->text->render($profile['meta_title'] ?? '', $data, 255),
            'meta_description' => $this->text->render($profile['meta_description'] ?? '', $data, 1024),
            'meta_keywords' => $this->text->render($profile['meta_keywords'] ?? '', $data, 1024),
            'content' => $content,
            'is_active' => $profile['publish'] ?? false,
            'page_layout' => '1column',
        ];
    }

    private function validate(array $profile, string $identity): void
    {
        if (array_diff(array_keys($profile), [...self::TEMPLATES, 'type', 'key', 'name', 'sections', 'publish'])
            || !is_string($profile['name'] ?? null) || Text::clean($profile['name']) === ''
            || mb_strlen($profile['name']) > 255
            || (array_key_exists('publish', $profile) && !is_bool($profile['publish']))
        ) {
            throw new LocalizedException(__('Check the fields, name and publish flag in landing profile %1.', $identity));
        }
        foreach (['title', 'url_key'] as $field) {
            if (!is_string($profile[$field] ?? null) || trim($profile[$field]) === '') {
                throw new LocalizedException(__('Landing profile %1 requires title and url_key templates.', $identity));
            }
        }
        foreach (self::TEMPLATES as $field) {
            if (array_key_exists($field, $profile)) {
                $this->validateText($profile[$field], $identity);
            }
        }
        $sections = $profile['sections'] ?? [];
        if ((!is_array($sections) || count($sections) > 4)
            || (array_key_exists('sections', $profile) && !is_array($profile['sections']))
        ) {
            throw new LocalizedException(__('Specify up to four text sections in landing profile %1.', $identity));
        }
        foreach ($sections as $section) {
            if (!$section instanceof \stdClass || array_diff(array_keys((array) $section), ['heading', 'text'])
                || !isset($section->text) || (property_exists($section, 'heading') && !is_string($section->heading))
            ) {
                throw new LocalizedException(__('Use a text template and optional heading for each section of %1.', $identity));
            }
            $this->validateText($section->heading ?? '', $identity);
            $this->validateText($section->text, $identity);
        }
    }

    private function validateText(mixed $value, string $identity): void
    {
        if (!is_string($value)) {
            throw new LocalizedException(__('Use plain text templates in landing profile %1.', $identity));
        }
        $this->text->validate($value);
    }
}
