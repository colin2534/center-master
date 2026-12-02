<?php

namespace App\Services\Audio;

use App\Models\AiApiIntegration;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AliyunAsrService
{
    // Aliyun OpenAI-compatible Qwen ASR: input_audio.data accepts a public URL or Data URL.
    // https://help.aliyun.com/zh/model-studio/qwen-asr-api-reference
    public function transcribe(string $audio): array
    {
        $integration = AiApiIntegration::requireDefault('asr');
        $response = Http::connectTimeout(20)->timeout(300)->withToken($integration->api_key)
            ->post(rtrim($integration->base_url, '/').'/'.ltrim($integration->endpoint_path ?: '/chat/completions', '/'), [
                'model' => $integration->model, 'stream' => false,
                'messages' => [['role' => 'user', 'content' => [
                    ['type' => 'input_audio', 'input_audio' => ['data' => $audio]],
                ]]],
                'asr_options' => ['enable_itn' => false],
            ]);
        if (!$response->successful()) {
            throw new RuntimeException('百炼语音识别失败（HTTP '.$response->status().'），请检查 ASR 模型 ID、权限及音频大小。');
        }
        $text = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
        if ($text === '') throw new RuntimeException('未识别到有效语音内容。');
        return ['text' => $text, 'segments' => []];
    }

    public function transcribeFile(string $path): array
    {
        if (!is_file($path) || filesize($path) > 7_500_000) {
            throw new RuntimeException('ASR 音频不存在或超过本地编码大小限制，请缩短音频后重试。');
        }
        return $this->transcribe('data:audio/mpeg;base64,'.base64_encode(file_get_contents($path)));
    }
}
