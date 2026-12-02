<?php

namespace App\Services\VideoGeneration;

use RuntimeException;

class WorkbenchVideoModelAdapter
{
    public function normalizeConfig(?array $config, string $fallbackModel): array
    {
        $config = $config ?? [];
        $provider = $this->clean($config['provider'] ?? 'yunwu') ?: 'yunwu';
        $model = $this->clean($config['model'] ?? $fallbackModel) ?: $fallbackModel;
        if ($provider === 'fenglang') {
            $config += ['submit_path' => '/videos', 'query_path' => '/tasks/{task_id}',
                'image_field' => 'reference_image_urls', 'image_transport' => 'url',
                'task_id_path' => 'task.id', 'status_path' => 'task.status',
                'progress_path' => 'task.progress', 'video_url_path' => 'task.videoUrl', 'error_path' => 'task.error'];
        }

        return [
            'transport' => $this->clean($config['transport'] ?? 'comfy'),
            'name' => $this->clean($config['name'] ?? ''),
            'provider' => $provider,
            'base_url' => rtrim($this->clean($config['base_url'] ?? ''), '/'),
            'api_key' => $this->clean($config['api_key'] ?? ''),
            'auth_type' => $this->clean($config['auth_type'] ?? 'bearer') ?: 'bearer',
            'api_key_header' => $this->clean($config['api_key_header'] ?? 'Authorization') ?: 'Authorization',
            'model' => $model,
            'submit_path' => '/'.ltrim($this->clean($config['submit_path'] ?? '/video/generations'), '/'),
            'query_path' => '/'.ltrim($this->clean($config['query_path'] ?? '/video/generations/{task_id}'), '/'),
            'image_field' => $this->clean($config['image_field'] ?? 'image_urls') ?: 'image_urls',
            'image_transport' => $this->clean($config['image_transport'] ?? 'auto') ?: 'auto',
            'task_id_path' => $this->clean($config['task_id_path'] ?? 'data.id') ?: 'data.id',
            'status_path' => $this->clean($config['status_path'] ?? 'data.status') ?: 'data.status',
            'progress_path' => $this->clean($config['progress_path'] ?? 'data.progress') ?: 'data.progress',
            'video_url_path' => $this->clean($config['video_url_path'] ?? 'data.video_url') ?: 'data.video_url',
            'error_path' => $this->clean($config['error_path'] ?? 'error.message') ?: 'error.message',
            'extra_payload_json' => $this->clean($config['extra_payload_json'] ?? ''),
            'extra_headers_json' => $this->clean($config['extra_headers_json'] ?? ''),
        ];
    }

    public function buildSubmitRequest(array $config, array $internal, callable $imageResolver): array
    {
        $this->assertConfigReady($config);

        $payload = [
            'model' => $config['model'],
            'prompt' => $this->clean($internal['prompt'] ?? ''),
            'aspect_ratio' => $this->clean($internal['aspect_ratio'] ?? '16:9') ?: '16:9',
            'resolution' => $this->clean($internal['resolution'] ?? '720p') ?: '720p',
            'duration' => (int) ($internal['duration'] ?? 5),
            'audio' => (bool) ($internal['audio'] ?? false),
        ];

        $source = $this->clean($internal['first_frame_url'] ?? '');
        $sources = array_values(array_filter(array_map(
            fn ($value): string => $this->clean($value),
            (array) ($internal['reference_images'] ?? [])
        )));
        if ($sources === [] && $source !== '') {
            $sources = [$source];
        }
        if ($sources !== []) {
            $imageValues = array_map(
                fn (string $value): string => $imageResolver($value, $config['image_transport']),
                $sources
            );
            foreach ($this->imageFields($config['image_field']) as $field) {
                $this->setPayloadValue($payload, $field, $this->imageFieldWantsArray($field) ? $imageValues : $imageValues[0]);
            }
        }

        foreach ($this->decodeJsonObject($config['extra_payload_json'], '额外请求参数') as $key => $value) {
            $payload[$key] = $value;
        }
        $payload['audio'] = (bool) ($internal['audio'] ?? false);

        if ($config['provider'] === 'toapis') {
            unset($payload['aspect_ratio']);
            if (! array_key_exists('watermark', $payload)) {
                $payload['watermark'] = false;
            }
        }

        if ($config['provider'] === 'youkou') {
            $payload['ratio'] = $payload['aspect_ratio'];
            unset($payload['aspect_ratio']);
            $payload['videos'] = array_values((array) ($internal['reference_videos'] ?? []));
            $payload['audios'] = array_values((array) ($internal['reference_audios'] ?? []));
            unset($payload['audio']);
        }

        if ($config['provider'] === 'fenglang') {
            $payload['seconds'] = $payload['duration'];
            $payload['generate_audio'] = (bool) ($internal['audio'] ?? false);
            $payload['reference_audio_urls'] = array_values((array) ($internal['reference_audios'] ?? []));
            $payload['reference_video_urls'] = array_values((array) ($internal['reference_videos'] ?? []));
            $payload['mode'] = ($sources !== [] || $payload['reference_audio_urls'] !== [] || $payload['reference_video_urls'] !== []) ? 'reference' : 'text';
            unset($payload['duration'], $payload['audio']);
        }

        if ($config['provider'] === 'apiz') {
            $params = $payload;
            unset($params['model']);
            $payload = [
                'model' => $config['model'],
                'params' => $params,
                'channel' => null,
                'callback_url' => null,
            ];
        }

        return [
            'provider' => $config['provider'],
            'url' => $this->joinUrl($config['base_url'], $config['submit_path']),
            'api_key' => $config['api_key'],
            'auth_type' => $config['auth_type'],
            'api_key_header' => $config['api_key_header'],
            'headers' => $this->decodeJsonObject($config['extra_headers_json'], '额外请求头'),
            'payload' => $payload,
            'diagnostics' => [
                'provider' => $config['provider'],
                'model' => $config['model'],
                'submit_path' => $config['submit_path'],
                'image_field' => $config['image_field'],
                'image_transport' => $config['image_transport'],
                'has_image' => $sources !== [],
                'payload_audio' => $config['provider'] === 'apiz' ? data_get($payload, 'params.audio') : ($payload['audio'] ?? null),
                'payload_audio_type' => gettype($config['provider'] === 'apiz' ? data_get($payload, 'params.audio') : ($payload['audio'] ?? null)),
            ],
        ];
    }

    public function buildStatusRequest(array $config, string $taskId): array
    {
        $this->assertConfigReady($config);

        $path = str_replace('{task_id}', rawurlencode($taskId), $config['query_path']);

        $request = [
            'provider' => $config['provider'],
            'url' => $this->joinUrl($config['base_url'], $path),
            'api_key' => $config['api_key'],
            'auth_type' => $config['auth_type'],
            'api_key_header' => $config['api_key_header'],
            'headers' => $this->decodeJsonObject($config['extra_headers_json'], '额外请求头'),
            'method' => 'get',
            'payload' => [],
        ];

        if ($config['provider'] === 'apiz') {
            $request['method'] = 'post';
            $request['payload'] = ['task_id' => $taskId];
        }

        return $request;
    }

    public function extractTaskId(mixed $data, array $config): string
    {
        $paths = array_values(array_unique(array_filter([
            $config['task_id_path'] ?? '',
            'task_id',
            'taskId',
            'id',
            'data.task_id',
            'data.taskId',
            'data.id',
            'data.task.id',
            'result.task_id',
            'result.id',
            'data.result.task_id',
            'data.result.id',
        ])));

        foreach ($paths as $path) {
            $value = data_get($data, $path);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
            if (is_int($value) || is_float($value)) {
                return (string) $value;
            }
        }

        return '';
    }

    public function normalizeTask(mixed $data, array $config): array
    {
        $rawStatus = strtolower((string) (
            data_get($data, $config['status_path'] ?? '')
            ?: data_get($data, 'status')
            ?: data_get($data, 'task_status')
            ?: data_get($data, 'state')
            ?: data_get($data, 'data.status')
            ?: data_get($data, 'data.task_status')
            ?: data_get($data, 'data.state')
            ?: 'unknown'
        ));

        $progress = (int) (
            data_get($data, $config['progress_path'] ?? '')
            ?: data_get($data, 'progress')
            ?: data_get($data, 'data.progress')
            ?: 0
        );

        $url = $this->extractVideoUrl($data, $config);
        $error = data_get($data, $config['error_path'] ?? '')
            ?: data_get($data, 'error.message')
            ?: data_get($data, 'data.error.message')
            ?: data_get($data, 'message')
            ?: data_get($data, 'data.message');

        return [
            'task_id' => $this->extractTaskId($data, $config),
            'status' => $this->normalizeStatus($rawStatus),
            'progress' => max(0, min(100, $progress)),
            'url' => $url,
            'video_url' => $url,
            'error' => is_string($error) ? trim($error) : '',
            'raw_status' => $rawStatus,
            'refunded' => (bool) data_get($data, 'task.refunded', false),
            'cost_cny' => $config['provider'] === 'fenglang' && is_numeric(data_get($data, 'task.cost'))
                ? round((float) data_get($data, 'task.cost') / 10, 4) : null,
        ];
    }

    public function extractVideoUrl(mixed $data, array $config): string
    {
        $paths = array_values(array_unique(array_filter([
            $config['video_url_path'] ?? '',
            'result.data.0.url',
            'data.result.data.0.url',
            'data.0.url',
            'result.url',
            'result.video_url',
            'data.url',
            'video_url',
            'data.video_url',
            'output.video_url',
            'data.output.video_url',
            'video.url',
            'data.video.url',
            'videos.0.url',
            'data.videos.0.url',
            'content_url',
            'data.content_url',
            'metadata.content_url',
            'metadata.url',
            'url',
            'output.0.url',
            'data.output.0.url',
        ])));

        foreach ($paths as $path) {
            $url = data_get($data, $path);
            if (is_string($url) && trim($url) !== '') {
                return trim($url);
            }
        }

        return '';
    }

    public function responsePreview(mixed $data): string
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded) || $encoded === '') {
            return '无法解析 JSON 响应';
        }

        return mb_substr($encoded, 0, 800);
    }

    private function assertConfigReady(array $config): void
    {
        if (($config['base_url'] ?? '') === '') {
            throw new RuntimeException('视频模型配置缺少 Base URL。');
        }
        if (($config['model'] ?? '') === '') {
            throw new RuntimeException('视频模型配置缺少模型名。');
        }
        if (($config['auth_type'] ?? 'bearer') !== 'none' && ($config['api_key'] ?? '') === '') {
            throw new RuntimeException('视频模型配置缺少 API Key。');
        }
    }

    private function imageFields(string $field): array
    {
        return array_values(array_filter(array_map(
            fn (string $item): string => trim($item),
            explode(',', $field)
        )));
    }

    private function imageFieldWantsArray(string $field): bool
    {
        return str_ends_with($field, '[]') || in_array($field, ['image_urls', 'images', 'input_image_urls', 'reference_image_urls'], true);
    }

    private function setPayloadValue(array &$payload, string $path, mixed $value): void
    {
        $path = trim($path);
        if ($path === '') {
            return;
        }

        $path = str_ends_with($path, '[]') ? substr($path, 0, -2) : $path;
        data_set($payload, $path, $value);
    }

    private function decodeJsonObject(string $json, string $label): array
    {
        $json = trim($json);
        if ($json === '') {
            return [];
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new RuntimeException($label.'必须是 JSON 对象。');
        }

        return $decoded;
    }

    private function normalizeStatus(string $rawStatus): string
    {
        return match ($rawStatus) {
            'success', 'succeeded', 'complete', 'completed', 'done' => 'completed',
            'failed', 'failure', 'error', 'cancelled', 'canceled' => 'failed',
            'pending', 'queued', 'created', 'waiting' => 'queued',
            'running', 'processing', 'in_progress' => 'processing',
            default => $rawStatus,
        };
    }

    private function joinUrl(string $baseUrl, string $path): string
    {
        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }

    private function clean(mixed $value): string
    {
        return trim((string) $value);
    }
}
