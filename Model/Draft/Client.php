<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Draft;

use Magento\Framework\HTTP\Client\CurlFactory;

/** Fixed destinations only. Do not persist headers, request data or error response bodies. */
class Client
{
    public function __construct(private readonly CurlFactory $clients)
    {
    }

    public function write(string $provider, string $model, string $key, string $prompt, ?float $temperature = null): string
    {
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,95}$/D', $model) || !$key || preg_match('/\s/', $key)) {
            throw new \InvalidArgumentException('Invalid provider configuration');
        }
        $http = $this->clients->create();
        $http->setTimeout(45);
        $http->setOption(CURLOPT_CONNECTTIMEOUT, 8);
        $http->setOption(CURLOPT_FOLLOWLOCATION, false);
        $http->addHeader('Content-Type', 'application/json');
        if ($provider === 'openai') {
            $url = 'https://api.openai.com/v1/responses';
            $http->addHeader('Authorization', 'Bearer ' . $key);
            $payload = ['model' => $model, 'input' => $prompt, 'store' => false, 'max_output_tokens' => 4096];
        } elseif ($provider === 'gemini') {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent';
            $http->addHeader('x-goog-api-key', $key);
            $payload = [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['maxOutputTokens' => 4096]
            ];
        } else {
            throw new \InvalidArgumentException('Unknown text provider');
        }
        if ($temperature !== null && $temperature >= 0 && $temperature <= 2) {
            if ($provider === 'openai') {
                $payload['temperature'] = $temperature;
            } else {
                $payload['generationConfig']['temperature'] = $temperature;
            }
        }
        $http->post($url, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        if ($http->getStatus() !== 200) {
            throw new \RuntimeException('Provider request failed', (int) $http->getStatus());
        }
        return $this->extract($provider, json_decode($http->getBody(), true, 64, JSON_THROW_ON_ERROR));
    }

    public function extract(string $provider, array $response): string
    {
        if ($provider === 'openai' && ($response['status'] ?? '') === 'completed') {
            foreach ($response['output'] ?? [] as $item) {
                foreach ($item['content'] ?? [] as $content) {
                    if (($content['type'] ?? '') === 'output_text' && !empty($content['text'])) {
                        return (string) $content['text'];
                    }
                }
            }
        } elseif ($provider === 'gemini' && ($response['candidates'][0]['finishReason'] ?? '') === 'STOP') {
            foreach ($response['candidates'][0]['content']['parts'] ?? [] as $part) {
                if (empty($part['thought']) && !empty($part['text'])) {
                    return (string) $part['text'];
                }
            }
        }
        throw new \UnexpectedValueException('Missing or incomplete text');
    }
}
