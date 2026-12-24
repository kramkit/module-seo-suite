<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use KramKit\SeoSuite\Model\Draft\Client;
use Magento\Framework\HTTP\Client\CurlFactory;
use RuntimeException;

class TranslationClient
{
    public function __construct(
        private readonly CurlFactory $clients,
        private readonly Client $responses
    ) {
    }

    public function write(string $provider, string $key, array $settings): string
    {
        $model = $settings['model'];
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,95}$/D', $model) || $key === '' || preg_match('/\s/', $key)) {
            throw new RuntimeException('Invalid FAQ translation provider configuration');
        }
        $http = $this->clients->create();
        $http->setTimeout(45);
        $http->setOption(CURLOPT_CONNECTTIMEOUT, 8);
        $http->setOption(CURLOPT_FOLLOWLOCATION, false);
        $http->addHeader('Content-Type', 'application/json');

        if ($provider === 'openai') {
            $url = 'https://api.openai.com/v1/responses';
            $http->addHeader('Authorization', 'Bearer ' . $key);
            $payload = [
                'model' => $model,
                'input' => $settings['prompt'],
                'instructions' => $settings['system'],
                'store' => false,
                'max_output_tokens' => $settings['max_tokens'],
            ];
            if ($settings['temperature'] !== null && preg_match('/^gpt-4(?:o|\.1)?(?:-|$)/D', $model)) {
                $payload['temperature'] = $settings['temperature'];
            }
        } elseif ($provider === 'gemini') {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent';
            $http->addHeader('x-goog-api-key', $key);
            $payload = [
                'contents' => [['parts' => [['text' => $settings['prompt']]]]],
                'systemInstruction' => ['parts' => [['text' => $settings['system']]]],
                'generationConfig' => ['maxOutputTokens' => $settings['max_tokens']],
            ];
            if ($settings['temperature'] !== null) {
                $payload['generationConfig']['temperature'] = $settings['temperature'];
            }
        } else {
            throw new RuntimeException('Unknown FAQ translation provider');
        }
        $http->post($url, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        if ($http->getStatus() !== 200) {
            throw new RuntimeException('FAQ translation provider request failed', (int) $http->getStatus());
        }

        return $this->responses->extract($provider, json_decode($http->getBody(), true, 64, JSON_THROW_ON_ERROR));
    }
}
