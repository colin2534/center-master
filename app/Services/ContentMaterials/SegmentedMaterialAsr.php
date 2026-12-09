<?php

namespace App\Services\ContentMaterials;

use App\Models\AiApiIntegration;
use App\Models\ContentMaterial;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;

class SegmentedMaterialAsr
{
    public function transcribe(ContentMaterial $material, string $audio): array
    {
        $integration = AiApiIntegration::requireDefault('asr');
        if ($integration->model !== 'qwen-audio-3.1-asr-flash') throw new RuntimeException('请在后台配置 qwen-audio-3.1-asr-flash 语音识别模型。');
        $parts = parse_url($integration->base_url);
        if (!in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) throw new RuntimeException('语音识别服务地址无效。');
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        $url = $origin.'/api/v1/services/aigc/multimodal-generation/generation';
        $dir = storage_path('app/private-material-asr/'.$material->id);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('无法准备音频分片。');
        $lock = fopen($dir.'/task.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('转录任务正在处理，请稍后刷新。');
        try {
            $hash = hash_file('sha256', $audio);
            $marker = $dir.'/source.sha256';
            if (!is_file($marker) || trim((string) file_get_contents($marker)) !== $hash) {
                foreach (glob($dir.'/part-*.wav') ?: [] as $file) @unlink($file);
                @unlink($dir.'/completed.json');
                $process = new Process(['ffmpeg', '-nostdin', '-y', '-i', $audio, '-map', '0:a:0', '-vn', '-ac', '1', '-ar', '16000', '-c:a', 'pcm_s16le', '-f', 'segment', '-segment_time', '180', '-reset_timestamps', '1', $dir.'/part-%05d.wav']);
                $process->setTimeout(300)->run();
                if (!$process->isSuccessful()) throw new RuntimeException('音轨切片失败，请检查视频是否包含音频。');
                file_put_contents($marker, $hash, LOCK_EX);
            }
            $files = glob($dir.'/part-*.wav') ?: [];
            sort($files);
            if (!$files) throw new RuntimeException('视频没有可转录的音轨。');
            $cache = $dir.'/completed.json';
            $done = is_file($cache) ? json_decode((string) file_get_contents($cache), true) : [];
            if (!is_array($done)) $done = [];
            $texts = [];
            foreach ($files as $index => $file) {
                $fileHash = hash_file('sha256', $file);
                if (($done[$index]['hash'] ?? null) === $fileHash) { $texts[] = (string) $done[$index]['text']; continue; }
                if (filesize($file) > 7 * 1024 * 1024) throw new RuntimeException('音频分片超过大小限制。');
                $material->forceFill(['transcription_progress' => '转录第 '.($index + 1).'/'.count($files).' 段'])->save();
                $response = Http::connectTimeout(20)->timeout(240)->withToken($integration->api_key)->withHeaders(['X-DashScope-SSE' => 'disable'])->post($url, [
                    'model' => $integration->model,
                    'input' => ['messages' => [['role' => 'user', 'content' => [['type' => 'input_audio', 'input_audio' => ['data' => 'data:audio/wav;base64,'.base64_encode(file_get_contents($file))]]]]]],
                    'parameters' => ['format' => 'wav', 'sample_rate' => 16000],
                ]);
                $body = $response->json() ?: [];
                if (!$response->successful() || !empty($body['code'])) throw new RuntimeException('百炼转录失败（HTTP '.$response->status().'），已完成分片已保留。');
                $text = data_get($body, 'output.text');
                if (!is_string($text)) throw new RuntimeException('百炼未返回转录结果，已完成分片已保留。');
                $text = trim($text);
                $done[$index] = ['hash' => $fileHash, 'text' => $text];
                file_put_contents($cache, json_encode($done, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX);
                $texts[] = $text;
            }
            return ['text' => implode("\n", array_filter($texts, fn ($text) => $text !== '')) ?: '（未识别到人声）', 'segments' => []];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
