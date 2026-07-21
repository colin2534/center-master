<?php

namespace App\Services\DigitalHuman;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class HeyGenDigitalHumanService
{
    public function configured(): bool
    {
        return $this->apiKey() !== '';
    }

    public function avatars(): array
    {
        $data = $this->request('GET', '/v3/avatars/looks', [
            'limit' => 50,
        ]);

        return $this->normalizeList($data, ['looks', 'avatars', 'data']);
    }

    public function voices(): array
    {
        $data = $this->request('GET', '/v3/voices');

        return $this->normalizeList($data, ['voices', 'data']);
    }

    public function me(): array
    {
        return $this->request('GET', '/v3/users/me');
    }

    public function createVideo(array $payload): array
    {
        return $this->request('POST', '/v3/videos', $payload, [
            'Idempotency-Key' => 'dh_video_'.Str::uuid()->toString(),
        ]);
    }

    public function video(string $videoId): array
    {
        return $this->request('GET', '/v3/videos/'.rawurlencode($videoId));
    }

    private function request(string $method, string $path, array $payload = [], array $extraHeaders = []): array
    {
        if (!$this->configured()) {
            throw new RuntimeException('数字人接口尚未配置，请联系开发者。');
        }

        try {
            $client = Http::acceptJson()
                ->connectTimeout(15)
                ->timeout(90)
                ->withHeaders(array_merge([
                    'X-Api-Key' => $this->apiKey(),
                    'Content-Type' => 'application/json',
                ], $extraHeaders));

            $response = strtoupper($method) === 'GET'
                ? $client->get($this->url($path), $payload)
                : $client->post($this->url($path), $payload);
        } catch (ConnectionException $e) {
            Log::warning('digital_human_connection_failed', [
                'provider' => 'heygen',
                'path' => $path,
                'message' => $e->getMessage(),
            ]);
            throw new RuntimeException('数字人服务连接超时，请稍后重试。', 0, $e);
        }

        if (!$response->successful()) {
            $this->logProviderError($path, $response);
            throw new RuntimeException($this->friendlyError($response));
        }

        $json = $response->json();
        if (!is_array($json)) {
            throw new RuntimeException('数字人服务返回格式异常，请稍后重试。');
        }

        return $json;
    }

    private function normalizeList(array $data, array $keys): array
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                return array_values($data[$key]);
            }
        }

        if (isset($data['data']) && is_array($data['data'])) {
            foreach ($keys as $key) {
                if (isset($data['data'][$key]) && is_array($data['data'][$key])) {
                    return array_values($data['data'][$key]);
                }
            }
        }

        return [];
    }

    private function friendlyError(Response $response): string
    {
        $status = $response->status();
        $body = $response->json();
        $rawMessage = is_array($body)
            ? (string) ($body['message'] ?? $body['error'] ?? data_get($body, 'data.message', ''))
            : '';

        if ($status === 401 || $status === 403) {
            return '数字人接口认证失败，请检查密钥或账号权限。';
        }

        if ($status === 402 || str_contains(strtolower($rawMessage), 'credit')) {
            return '数字人账号额度不足，请充值或更换接口账号。';
        }

        if ($status === 422 || $status === 400) {
            return '数字人生成参数不完整，请检查形象 ID、音色 ID 和文案。';
        }

        if ($status === 429) {
            return '数字人服务请求过于频繁，请稍后再试。';
        }

        if ($status >= 500) {
            return '数字人服务暂时不可用，请稍后重试。';
        }

        return $rawMessage !== '' ? $rawMessage : '数字人任务提交失败，请稍后重试。';
    }

    private function logProviderError(string $path, Response $response): void
    {
        $body = $response->json();
        Log::warning('digital_human_provider_failed', [
            'provider' => 'heygen',
            'path' => $path,
            'status' => $response->status(),
            'message' => is_array($body) ? ($body['message'] ?? $body['error'] ?? null) : null,
        ]);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.heygen.base_url', 'https://api.heygen.com'), '/').'/'.ltrim($path, '/');
    }

    private function apiKey(): string
    {
        return trim((string) config('services.heygen.api_key', ''));
    }
}
