<?php

namespace App\Services\Production;

use App\Models\AiApiIntegration;
use App\Models\ProductionVoice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class BailianVoiceService
{
    public const MODELS = ['cosyvoice-v3.5-flash', 'cosyvoice-v3.5-plus', 'cosyvoice-v3-flash', 'cosyvoice-v3-plus', 'cosyvoice-v2'];

    public function integration(): AiApiIntegration
    {
        $provider = AiApiIntegration::query()->where('category', 'audio')->where('provider', 'aliyun')->where('enabled', true)->orderByDesc('is_default')->first();
        if (!$provider || !filled($provider->api_key)) throw new RuntimeException('请先在后台配置百炼语音服务。');
        $url = parse_url($provider->base_url);
        $host = strtolower((string) ($url['host'] ?? ''));
        if (($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['port']) ||
            !($host === 'dashscope.aliyuncs.com' || preg_match('/^[a-z0-9-]+\.cn-beijing\.maas\.aliyuncs\.com$/', $host))) {
            throw new RuntimeException('请在后台语音合成配置中填写百炼官方 HTTPS 地址。');
        }
        if (!in_array($provider->model, self::MODELS, true)) throw new RuntimeException('请配置支持的百炼 CosyVoice 模型。');
        return $provider;
    }

    public function create(int $userId, array $data): ProductionVoice
    {
        $provider = $this->integration();
        $host = strtolower((string) parse_url($provider->base_url, PHP_URL_HOST));
        $mode = $data['mode'];
        $model = $mode === 'existing' ? ($data['model'] ?? $provider->model) : $provider->model;
        $preview = null;
        if ($mode === 'existing') {
            $voiceId = trim($data['voice_id'] ?? '');
            if (!preg_match('/^[a-zA-Z0-9_.-]{1,250}$/', $voiceId) || !in_array($model, self::MODELS, true)) throw new RuntimeException('请填写正确的音色 ID 和绑定模型。');
        } else {
            $input = ['action' => 'create_voice', 'target_model' => $model, 'prefix' => 'production'];
            if ($mode === 'designed') {
                $input += ['voice_prompt' => trim($data['description']), 'preview_text' => '大家好，欢迎使用新媒体工作台，接下来请试听这段声音。', 'language_hints' => ['zh']];
            } else {
                if (!empty($data['audio_file'])) {
                    $input['audio'] = $this->referenceAudio($data['audio_file']);
                } else {
                $url = parse_url($data['audio_url']);
                $audioHost = strtolower((string) ($url['host'] ?? ''));
                if (($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['port']) || filter_var($audioHost, FILTER_VALIDATE_IP) || !str_contains($audioHost, '.') || preg_match('/(^|\.)(localhost|local|internal)$/', $audioHost)) throw new RuntimeException('请填写公网可访问的 HTTPS 音频地址。');
                $input['url'] = $data['audio_url'];
                }
            }
            $response = Http::acceptJson()->withToken($provider->api_key)->timeout(120)->withoutRedirecting()
                ->post('https://'.$host.'/api/v1/services/audio/tts/customization', [
                    'model' => 'voice-enrollment', 'input' => $input,
                    'parameters' => ['sample_rate' => 24000, 'response_format' => 'wav'],
                ]);
            if (!$response->successful()) {
                $code = (string) $response->json('code', '');
                $requestId = (string) $response->json('request_id', '');
                $code = preg_match('/^[a-zA-Z0-9_.-]{1,80}$/', $code) ? $code : '';
                $requestId = preg_match('/^[a-zA-Z0-9_.-]{1,100}$/', $requestId) ? $requestId : '';
                logger()->warning('Bailian voice creation rejected', [
                    'mode' => $mode, 'model' => $model, 'status' => $response->status(),
                    'code' => $code, 'request_id' => $requestId,
                ]);
                $hint = match ($response->status()) {
                    401, 403 => '百炼授权失败，请检查语音服务的密钥和业务空间。',
                    429 => '百炼请求频率受限，请稍后再试。',
                    default => '百炼音色创建失败（HTTP '.$response->status().($code ? ' / '.$code : '').'）。',
                };
                throw new RuntimeException($hint.($requestId ? ' 请求编号：'.$requestId : ''));
            }
            $body = $response->json();
            if (isset($body['code']) && !in_array((string) $body['code'], ['0', '200'], true)) throw new RuntimeException('音色服务拒绝请求，请检查服务商控制台。');
            $voiceId = (string) data_get($body, 'output.voice_id', '');
            if (!$voiceId) throw new RuntimeException('服务未返回音色 ID，请先检查服务商记录，避免重复创建。');
            $sample = data_get($body, 'output.preview_audio.data');
            if (is_string($sample) && strlen($sample) <= 40 * 1024 * 1024) {
                $bytes = base64_decode($sample, true);
                if ($bytes !== false && str_starts_with($bytes, 'RIFF')) {
                    $preview = 'production/'.$userId.'/'.Str::uuid().'.wav';
                    Storage::disk('local')->put($preview, $bytes);
                }
            }
        }
        return ProductionVoice::create(['user_id' => $userId, 'name' => $data['name'], 'voice_id' => $voiceId,
            'model' => $model, 'workspace_host' => $host, 'kind' => $mode, 'preview_path' => $preview, 'active' => true]);
    }

    private function referenceAudio(\Illuminate\Http\UploadedFile $file): string
    {
        $format = match (strtolower($file->getClientOriginalExtension())) {
            'wav' => 'wav', 'mp3' => 'mp3', 'm4a' => 'mov',
            default => throw new RuntimeException('请上传 WAV、MP3 或 M4A 文件。'),
        };
        $process = new Process(['ffmpeg', '-nostdin', '-v', 'error', '-protocol_whitelist', 'file,pipe',
            '-f', $format, ...($format === 'mov' ? ['-enable_drefs', '0'] : []), '-i', $file->getRealPath(), '-map', '0:a:0',
            '-t', '60', '-ac', '1', '-ar', '24000', '-c:a', 'pcm_s16le', '-f', 'wav', 'pipe:1']);
        $process->setTimeout(25);
        try {
            $process->run();
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException) {
            throw new RuntimeException('参考音频处理超时，请上传较短的录音。');
        }
        $bytes = $process->getOutput();
        if (!$process->isSuccessful() || strlen($bytes) <= 78 || !str_starts_with($bytes, 'RIFF')) {
            throw new RuntimeException('无法读取参考音频，请确认文件能正常播放且含有音轨。');
        }
        // FFmpeg uses unknown-length markers for WAV written to a pipe.
        $bytes = substr_replace($bytes, pack('V', strlen($bytes) - 8), 4, 4);
        for ($offset = 12; $offset + 8 <= strlen($bytes);) {
            if (substr($bytes, $offset, 4) === 'data') {
                $bytes = substr_replace($bytes, pack('V', strlen($bytes) - $offset - 8), $offset + 4, 4);
                break;
            }
            $length = unpack('V', substr($bytes, $offset + 4, 4))[1];
            $offset += 8 + $length + ($length % 2);
        }
        return 'data:audio/wav;base64,'.base64_encode($bytes);
    }

    public function synthesize(ProductionVoice $voice, string $text, float $rate, int $volume, ?string $instruction): string
    {
        $provider = $this->integration();
        $host = strtolower((string) parse_url($provider->base_url, PHP_URL_HOST));
        if (!$voice->active || $voice->workspace_host !== $host) throw new RuntimeException('音色已停用或百炼业务空间已更换。');
        $input = ['text' => $text, 'voice' => $voice->voice_id, 'rate' => $rate, 'volume' => $volume, 'format' => 'wav', 'sample_rate' => 24000];
        if ($instruction) $input['instruction'] = $instruction;
        $response = Http::acceptJson()->withToken($provider->api_key)->timeout(120)->withoutRedirecting()
            ->post('https://'.$host.'/api/v1/services/audio/tts/SpeechSynthesizer', ['model' => $voice->model, 'input' => $input]);
        if (!$response->successful()) throw new RuntimeException('语音合成请求失败，请检查服务商记录；不会自动重复提交。');
        $body = $response->json();
        if (isset($body['code']) && !in_array((string) $body['code'], ['0', '200'], true)) throw new RuntimeException('语音合成服务拒绝请求，请检查服务商控制台。');
        $url = (string) data_get($body, 'output.audio.url', '');
        $parsed = parse_url($url);
        $downloadHost = strtolower((string) ($parsed['host'] ?? ''));
        if (($parsed['scheme'] ?? '') === 'http' && preg_match('/^dashscope-result-[a-z0-9-]+\.oss-[a-z0-9-]+\.aliyuncs\.com$/', $downloadHost)) {
            $url = 'https://'.substr($url, 7); $parsed['scheme'] = 'https';
        }
        if (($parsed['scheme'] ?? '') !== 'https' || isset($parsed['user']) || isset($parsed['port']) || !($downloadHost === 'aliyuncs.com' || str_ends_with($downloadHost, '.aliyuncs.com'))) throw new RuntimeException('音频结果地址不在服务商域名范围内。');
        $download = Http::timeout(90)->withoutRedirecting()->withOptions(['stream' => true])->get($url);
        if (!$download->successful() || (int) $download->header('Content-Length') > 32 * 1024 * 1024) throw new RuntimeException('音频下载失败或文件过大，请检查服务商记录。');
        $stream = $download->toPsrResponse()->getBody(); $bytes = '';
        while (!$stream->eof()) {
            $bytes .= $stream->read(65536);
            if (strlen($bytes) > 32 * 1024 * 1024) throw new RuntimeException('音频文件超过大小上限。');
        }
        if (strlen($bytes) < 44 || !str_starts_with($bytes, 'RIFF') || substr($bytes, 8, 4) !== 'WAVE') throw new RuntimeException('服务未返回有效 WAV 音频。');
        // Some Bailian results contain an unfinished streaming length in the WAV header.
        for ($offset = 12, $total = strlen($bytes); $offset + 8 <= $total;) {
            $name = substr($bytes, $offset, 4);
            $length = unpack('V', substr($bytes, $offset + 4, 4))[1];
            if ($name === 'data' && $length >= 0x7fff0000) {
                $length = $total - $offset - 8;
                $bytes = substr_replace($bytes, pack('V', $total - 8), 4, 4);
                $bytes = substr_replace($bytes, pack('V', $length), $offset + 4, 4);
            }
            if ($offset + 8 + $length > $total) throw new RuntimeException('音频数据不完整，请检查服务商记录。');
            $offset += 8 + $length + ($length % 2);
        }
        return $bytes;
    }
}
