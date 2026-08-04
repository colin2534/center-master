<?php

namespace App\Services\ContentMaterials;

use App\Models\ContentMaterial;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;

class MaterialTranscriptionService
{
    public function __construct(private readonly ContentMaterialMediaCacheService $mediaCache)
    {
    }

    public function submit(ContentMaterial $material): ContentMaterial
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        if (trim((string) config('voice_clone.api_key', '')) === '') {
            throw new RuntimeException('转录服务当前不可用，请联系开发者完成配置。');
        }

        $workDir = storage_path('app/transcription-tmp');
        if (!is_dir($workDir) && !mkdir($workDir, 0775, true) && !is_dir($workDir)) {
            throw new RuntimeException('转录任务暂时无法准备，请稍后重试。');
        }

        $token = uniqid('material_'.$material->id.'_', true);
        $video = $workDir.'/'.$token.'.mp4';
        $audio = $workDir.'/'.$token.'.mp3';

        $material->forceFill([
            'transcription_status' => 'processing',
            'transcription_error' => null,
        ])->save();

        try {
            if (!$this->extractRemoteVideoAudio($material, $audio)) {
                if (!$this->downloadSourceAudio($material, $audio)) {
                    if (!$this->mediaCache->isCached($material)) {
                        $this->mediaCache->cache($material);
                        $material = $material->fresh();
                    }

                    if (!$this->mediaCache->isCached($material)) {
                        throw new RuntimeException('视频音轨暂时无法提取，请稍后重试。');
                    }

                    copy($this->mediaCache->path($material), $video);
                    $process = new Process(['ffmpeg', '-y', '-i', $video, '-vn', '-ac', '1', '-ar', '16000', '-b:a', '64k', $audio]);
                    $process->setTimeout(150)->run();

                    if (!$process->isSuccessful() || !is_file($audio) || filesize($audio) < 256) {
                        throw new RuntimeException('视频音轨暂时无法提取，请稍后重试。');
                    }
                }
            }

            $response = $this->http()
                ->attach('audio', fopen($audio, 'r'), 'material.mp3')
                ->post($this->url((string) env('VOICE_CLONE_ASR_PATH', '/v1/asr')), [
                    'language' => null,
                    'ignore_timestamps' => false,
                ]);

            if (!$response->successful()) {
                throw new RuntimeException('口播转录暂时未完成，请稍后重试。');
            }

            $data = $response->json() ?: [];
            $text = trim((string) ($data['text'] ?? ''));
            if ($text === '') {
                throw new RuntimeException('未识别到可用口播内容，请检查原视频后重试。');
            }

            $segments = collect($data['segments'] ?? [])->map(fn ($item) => [
                'text' => (string) ($item['text'] ?? ''),
                'start' => $item['start'] ?? null,
                'end' => $item['end'] ?? null,
            ])->filter(fn ($item) => $item['text'] !== '')->values()->all();

            $material->forceFill([
                'transcription_status' => 'completed',
                'transcription_error' => null,
                'transcript' => $text,
                'cleaned_text' => $text,
                'transcript_segments' => $segments,
                'transcribed_at' => now(),
            ])->save();
        } catch (ConnectionException) {
            $material->forceFill([
                'transcription_status' => 'failed',
                'transcription_error' => '转录服务暂时无法连接，请稍后重试。',
            ])->save();
            throw new RuntimeException('转录服务暂时无法连接，请稍后重试。');
        } catch (RuntimeException $exception) {
            $material->forceFill([
                'transcription_status' => 'failed',
                'transcription_error' => $exception->getMessage(),
            ])->save();
            throw $exception;
        } finally {
            @unlink($video);
            @unlink($audio);
        }

        return $material->fresh();
    }

    public function refresh(ContentMaterial $material): ContentMaterial
    {
        if (
            in_array($material->transcription_status, ['pending', 'processing'], true)
            && $material->updated_at
            && $material->updated_at->lt(now()->subMinutes(8))
        ) {
            $material->forceFill([
                'transcription_status' => 'failed',
                'transcription_error' => '转录任务超时，请重新发起。常见原因是原视频音频地址过期或转录服务响应过慢。',
            ])->save();
        }

        return $material->fresh();
    }

    private function http()
    {
        $request = Http::connectTimeout((int) config('voice_clone.connect_timeout', 60))
            ->timeout((int) config('voice_clone.timeout', 300))
            ->withToken((string) config('voice_clone.api_key'));

        $proxy = trim((string) config('voice_clone.proxy', ''));

        return $proxy !== '' ? $request->withOptions(['proxy' => $proxy]) : $request;
    }

    private function url(string $path): string
    {
        return rtrim((string) config('voice_clone.base_url', 'https://api.fish.audio'), '/').'/'.ltrim($path, '/');
    }

    private function downloadSourceAudio(ContentMaterial $material, string $audioPath): bool
    {
        foreach ($this->sourceAudioUrls($material) as $url) {
            @unlink($audioPath);

            try {
                $response = Http::connectTimeout(8)
                    ->timeout(60)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126 Safari/537.36',
                        'Referer' => $material->source_platform === 'douyin' ? 'https://www.douyin.com/' : (string) $material->source_url,
                    ])
                    ->sink($audioPath)
                    ->get($url);

                if ($response->successful() && is_file($audioPath) && filesize($audioPath) > 256) {
                    return true;
                }
            } catch (\Throwable) {
                @unlink($audioPath);
            }
        }

        return false;
    }

    private function sourceAudioUrls(ContentMaterial $material): array
    {
        $payload = $material->source_payload;
        if (!is_array($payload)) {
            return [];
        }

        $urls = [];
        foreach ((array) data_get($payload, 'music.play_url.url_list', []) as $url) {
            if (is_string($url) && $url !== '') {
                $urls[] = $url;
            }
        }

        $uri = data_get($payload, 'music.play_url.uri');
        if (is_string($uri) && str_starts_with($uri, 'http')) {
            $urls[] = $uri;
        }

        return array_values(array_unique($urls));
    }

    private function extractRemoteVideoAudio(ContentMaterial $material, string $audioPath): bool
    {
        if (!filled($material->media_url)) {
            return false;
        }

        @unlink($audioPath);
        $referer = $material->source_platform === 'douyin' ? 'https://www.douyin.com/' : (string) $material->source_url;
        $headers = "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126 Safari/537.36\r\n";
        if ($referer !== '') {
            $headers .= "Referer: {$referer}\r\n";
        }

        $process = new Process([
            'ffmpeg', '-y', '-headers', $headers, '-i', (string) $material->media_url,
            '-vn', '-ac', '1', '-ar', '16000', '-b:a', '64k', $audioPath,
        ]);
        $process->setTimeout(120)->run();

        return $process->isSuccessful() && is_file($audioPath) && filesize($audioPath) > 256;
    }
}
