<?php

namespace App\Http\Controllers\User;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\AiApiIntegration;
use App\Services\VoiceBillingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class VoiceCloneController extends Controller
{
    public function voices(Request $request)
    {
        return response()->json([
            'code' => 200,
            'msg' => 'success',
            'data' => [
                'voices' => $this->readVoices((int) $request->user()->id),
                'configured' => $this->apiKey() !== '',
                'tts_model' => $this->ttsModel(),
            ],
        ]);
    }

    public function createVoice(Request $request, VoiceBillingService $billing)
    {
        if ($this->apiKey() === '') {
            return response()->json([
                'code' => 500,
                'msg' => '音色服务暂未配置，请先在后台 API 接入管理中配置音频接口。',
            ], 500);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:80',
            'description' => 'nullable|string|max:500',
            'transcript' => 'nullable|string|max:2000',
            'audio' => 'required|file|max:'.(int) config('voice_clone.max_upload_kb', 51200),
        ]);

        try {
            $billing->assertEnoughBalance((int) $request->user()->id, $billing->voiceCloneFee());
        } catch (RunException $e) {
            return response()->json(['code' => 402, 'msg' => $e->getMessage()], 402);
        }

        /** @var UploadedFile $audio */
        $audio = $request->file('audio');
        $extension = strtolower($audio->getClientOriginalExtension() ?: '');
        if (!in_array($extension, ['wav', 'mp3', 'm4a', 'opus'], true)) {
            return response()->json([
                'code' => 422,
                'msg' => '音频格式暂只支持 wav、mp3、m4a、opus。',
            ], 422);
        }

        $fields = [
            'type' => 'tts',
            'title' => trim((string) $validated['title']),
            'train_mode' => 'fast',
            'visibility' => 'private',
            'description' => trim((string) ($validated['description'] ?? '')),
            'enhance_audio_quality' => 'true',
            'generate_sample' => 'false',
        ];

        $transcript = trim((string) ($validated['transcript'] ?? ''));
        if ($transcript !== '') {
            $fields['texts[]'] = $transcript;
        }

        $multipart = [];
        foreach ($fields as $name => $value) {
            $multipart[] = ['name' => $name, 'contents' => (string) $value];
        }
        $multipart[] = [
            'name' => 'voices',
            'contents' => fopen($audio->getRealPath(), 'r'),
            'filename' => $audio->getClientOriginalName(),
        ];

        try {
            $response = $this->voiceHttp()
                ->send('POST', $this->url((string) config('voice_clone.create_model_path', '/model')), [
                    'multipart' => $multipart,
                ]);
        } catch (ConnectionException $e) {
            return $this->providerConnectionError($e);
        }

        if (!$response->successful()) {
            return $this->providerError($response);
        }

        $data = $response->json();
        $voiceId = (string) ($data['_id'] ?? $data['id'] ?? '');
        if ($voiceId === '') {
            return response()->json([
                'code' => 500,
                'msg' => '音色创建成功但未返回音色 ID，请检查语音服务响应格式。',
            ], 500);
        }

        $voice = [
            'id' => $voiceId,
            'title' => (string) ($data['title'] ?? $fields['title']),
            'description' => (string) ($data['description'] ?? $fields['description']),
            'state' => (string) ($data['state'] ?? 'created'),
            'visibility' => (string) ($data['visibility'] ?? 'private'),
            'sample_name' => $audio->getClientOriginalName(),
            'created_at' => (string) ($data['created_at'] ?? Carbon::now()->toDateTimeString()),
            'updated_at' => Carbon::now()->toDateTimeString(),
        ];

        $voices = $this->upsertVoice($this->readVoices((int) $request->user()->id), $voice);
        $this->writeVoices((int) $request->user()->id, $voices);

        try {
            $billingData = $billing->chargeVoiceClone((int) $request->user()->id, [
                'voice_id' => $voiceId,
                'title' => $voice['title'],
                'provider' => 'fish_audio',
            ]);
        } catch (RunException $e) {
            return response()->json(['code' => 402, 'msg' => $e->getMessage()], 402);
        }

        return response()->json([
            'code' => 200,
            'msg' => '音色已创建',
            'data' => [
                'voice' => $voice,
                'voices' => $voices,
                'billing' => $billingData,
            ],
        ]);
    }

    public function synthesize(Request $request, VoiceBillingService $billing)
    {
        if ($this->apiKey() === '') {
            return response()->json([
                'code' => 500,
                'msg' => '音色服务暂未配置，请先在后台 API 接入管理中配置音频接口。',
            ], 500);
        }

        $validated = $request->validate([
            'voice_id' => 'required|string|max:160',
            'text' => 'required|string|max:5000',
            'format' => 'nullable|in:mp3,wav,opus,pcm',
            'latency' => 'nullable|in:normal,balanced,low',
            'speed' => 'nullable|numeric|min:0.5|max:2',
        ]);

        $format = (string) ($validated['format'] ?? 'mp3');
        $text = trim((string) $validated['text']);
        try {
            $estimate = $billing->estimateTts($text);
            $billing->assertEnoughBalance((int) $request->user()->id, (float) $estimate['billed_amount']);
        } catch (RunException $e) {
            return response()->json(['code' => 402, 'msg' => $e->getMessage()], 402);
        }

        $payload = [
            'text' => $text,
            'reference_id' => trim((string) $validated['voice_id']),
            'temperature' => 0.7,
            'top_p' => 0.7,
            'prosody' => [
                'speed' => (float) ($validated['speed'] ?? 1),
                'volume' => 0,
                'normalize_loudness' => true,
            ],
            'chunk_length' => 300,
            'normalize' => true,
            'format' => $format,
            'sample_rate' => $format === 'opus' ? 48000 : 44100,
            'mp3_bitrate' => 128,
            'latency' => (string) ($validated['latency'] ?? 'normal'),
            'max_new_tokens' => 1024,
            'repetition_penalty' => 1.2,
            'min_chunk_length' => 50,
            'condition_on_previous_chunks' => true,
            'early_stop_threshold' => 1,
        ];

        try {
            $response = $this->voiceHttp()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'model' => $this->ttsModel(),
                ])
                ->post($this->url((string) config('voice_clone.tts_path', '/v1/tts')), $payload);
        } catch (ConnectionException $e) {
            return $this->providerConnectionError($e);
        }

        if (!$response->successful()) {
            return $this->providerError($response);
        }

        $contentType = (string) $response->header('Content-Type', '');
        if (str_contains($contentType, 'application/json')) {
            $data = $response->json();
            return response()->json([
                'code' => 500,
                'msg' => (string) ($data['message'] ?? '音频服务没有返回可播放音频，请重试。'),
            ], 500);
        }

        $body = $response->body();
        if ($body === '') {
            return response()->json([
                'code' => 500,
                'msg' => '音频服务返回为空，请重试。',
            ], 500);
        }

        $extension = $format === 'pcm' ? 'pcm' : $format;
        $path = sprintf(
            'voice-clone/%d/%s.%s',
            (int) $request->user()->id,
            Carbon::now()->format('Ymd_His').'_'.Str::lower(Str::random(8)),
            $extension
        );

        Storage::disk('audio')->put($path, $body);
        $url = $request->getSchemeAndHttpHost().'/uploads/audios/'.str_replace('\\', '/', $path);

        try {
            $billingData = $billing->chargeTts((int) $request->user()->id, $text, [
                'voice_id' => $payload['reference_id'],
                'model' => $this->ttsModel(),
                'format' => $format,
            ]);
        } catch (RunException $e) {
            return response()->json(['code' => 402, 'msg' => $e->getMessage()], 402);
        }

        return response()->json([
            'code' => 200,
            'msg' => '语音已生成',
            'data' => [
                'url' => $url,
                'path' => $path,
                'format' => $format,
                'voice_id' => $payload['reference_id'],
                'created_at' => Carbon::now()->toDateTimeString(),
                'billing' => $billingData,
            ],
        ]);
    }

    private function apiKey(): string
    {
        $integration = $this->defaultAudioIntegration();

        return trim((string) ($integration?->api_key ?: config('voice_clone.api_key', '')));
    }

    private function voiceHttp(): PendingRequest
    {
        $request = Http::connectTimeout((int) config('voice_clone.connect_timeout', 60))
            ->timeout((int) config('voice_clone.timeout', 300))
            ->retry(2, 1200)
            ->withToken($this->apiKey());

        $proxy = trim((string) config('voice_clone.proxy', ''));
        if ($proxy !== '') {
            $request = $request->withOptions(['proxy' => $proxy]);
        }

        return $request;
    }

    private function url(string $path): string
    {
        $integration = $this->defaultAudioIntegration();
        $baseUrl = (string) ($integration?->base_url ?: config('voice_clone.base_url', 'https://api.fish.audio'));

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }

    private function ttsModel(): string
    {
        $integration = $this->defaultAudioIntegration();

        return (string) ($integration?->model ?: config('voice_clone.tts_model', 's2-pro'));
    }

    private function defaultAudioIntegration(): ?AiApiIntegration
    {
        try {
            return AiApiIntegration::defaultFor(AiApiIntegration::CATEGORY_AUDIO);
        } catch (Throwable) {
            return null;
        }
    }

    private function readVoices(int $userId): array
    {
        $path = $this->voicesPath($userId);
        if (!Storage::disk('local')->exists($path)) {
            return [];
        }

        $decoded = json_decode((string) Storage::disk('local')->get($path), true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    private function writeVoices(int $userId, array $voices): void
    {
        Storage::disk('local')->put(
            $this->voicesPath($userId),
            json_encode(array_values($voices), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    private function voicesPath(int $userId): string
    {
        return 'voice-clone/users/'.$userId.'/voices.json';
    }

    private function upsertVoice(array $voices, array $voice): array
    {
        foreach ($voices as $index => $item) {
            if (($item['id'] ?? '') === $voice['id']) {
                $voices[$index] = array_merge($item, $voice);
                return array_values($voices);
            }
        }

        array_unshift($voices, $voice);

        return array_values($voices);
    }

    private function providerError(\Illuminate\Http\Client\Response $response)
    {
        $data = $response->json();
        $message = is_array($data)
            ? (string) ($data['message'] ?? $data['error']['message'] ?? $data['error'] ?? '')
            : '';

        if ($message === '') {
            $message = '音色服务调用失败，HTTP '.$response->status();
        }

        return response()->json([
            'code' => $response->status(),
            'msg' => $message,
        ], min(max($response->status(), 400), 599));
    }

    private function providerConnectionError(ConnectionException $e)
    {
        return response()->json([
            'code' => 502,
            'msg' => 'Fish Audio 连接失败：请确认服务器代理正在运行后重试。'.$e->getMessage(),
        ], 502);
    }
}
