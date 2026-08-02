<?php

namespace App\Http\Controllers\User;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\AiApiIntegration;
use App\Models\TalkingHeadProject;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use App\Services\UserActions;
use App\Services\Workflow\YunwuBilling;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class TalkingHeadProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = TalkingHeadProject::query()
            ->where('user_id', (int) $request->user()->id)
            ->latest('updated_at')
            ->get()
            ->map(fn (TalkingHeadProject $project) => $project->toWorkbenchArray());

        return $this->Success(['items' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => 'nullable|string|max:120',
            'source_text' => 'nullable|string|max:100000',
        ]);

        $project = TalkingHeadProject::query()->create([
            'user_id' => (int) $request->user()->id,
            'title' => trim((string) ($data['title'] ?? '')) ?: '未命名口播项目',
            'payload' => [
                'source_type' => 'manual',
                'source_text' => (string) ($data['source_text'] ?? ''),
                'final_script' => '',
                'audio_url' => '',
                'presenter_video_url' => '',
                'transcript' => '',
                'transcript_segments' => [],
                'motion_cards' => [],
                'presenter_provider' => 'deferred',
            ],
        ]);

        return $this->Success($project->toWorkbenchArray(true), '口播项目已创建。');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->Success($this->owned($request, $id)->toWorkbenchArray(true));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $project = $this->owned($request, $id);
        $previousPayload = $project->payload ?: [];
        $data = $request->validate([
            'title' => 'sometimes|string|max:120',
            'status' => 'sometimes|in:draft,ready,completed,archived',
            'current_step' => 'sometimes|integer|min:1|max:5',
            'payload' => 'sometimes|array',
            'script_confirmed' => 'sometimes|boolean',
            'audio_confirmed' => 'sometimes|boolean',
        ]);

        $project->fill(collect($data)->only(['title', 'status', 'current_step', 'payload'])->all());
        if (
            array_key_exists('payload', $data)
            && (string) ($data['payload']['final_script'] ?? '') !== (string) ($previousPayload['final_script'] ?? '')
            && !array_key_exists('script_confirmed', $data)
        ) {
            $project->script_confirmed_at = null;
        }
        if (
            array_key_exists('payload', $data)
            && (string) ($data['payload']['audio_url'] ?? '') !== (string) ($previousPayload['audio_url'] ?? '')
            && !array_key_exists('audio_confirmed', $data)
        ) {
            $project->audio_confirmed_at = null;
        }
        if (array_key_exists('script_confirmed', $data)) {
            $project->script_confirmed_at = $data['script_confirmed'] ? now() : null;
        }
        if (array_key_exists('audio_confirmed', $data)) {
            $project->audio_confirmed_at = $data['audio_confirmed'] ? now() : null;
        }
        $project->save();

        return $this->Success($project->fresh()->toWorkbenchArray(true), '草稿已保存。');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $project = $this->owned($request, $id);
        $directory = public_path("uploads/talking-head/{$project->user_id}/{$project->id}");
        $project->delete();
        if (is_dir($directory)) {
            File::deleteDirectory($directory);
        }

        return $this->Success(['id' => $id], '项目已删除。');
    }

    public function upload(Request $request, int $id): JsonResponse
    {
        $project = $this->owned($request, $id);
        $data = $request->validate([
            'kind' => 'required|in:audio,presenter_video',
            'file' => 'required|file|max:204800',
        ]);
        $file = $request->file('file');
        $kind = $data['kind'];
        $allowed = $kind === 'audio'
            ? ['mp3', 'wav', 'm4a', 'aac', 'ogg', 'opus']
            : ['mp4', 'webm', 'mov', 'm4v'];
        $extension = strtolower((string) $file->getClientOriginalExtension());
        abort_unless(in_array($extension, $allowed, true), 422, '文件格式不受支持。');

        $directory = public_path("uploads/talking-head/{$project->user_id}/{$project->id}");
        File::ensureDirectoryExists($directory, 0775, true);
        $name = $kind.'-'.now()->format('YmdHis').'-'.Str::lower(Str::random(6)).'.'.$extension;
        $file->move($directory, $name);
        $url = "/uploads/talking-head/{$project->user_id}/{$project->id}/{$name}";

        $payload = $project->payload ?: [];
        $payload[$kind === 'audio' ? 'audio_url' : 'presenter_video_url'] = $url;
        if ($kind === 'audio') {
            $payload['transcript'] = '';
            $payload['transcript_segments'] = [];
            $project->audio_confirmed_at = null;
        }
        $project->forceFill(['payload' => $payload])->save();

        return $this->Success(['url' => $url, 'project' => $project->fresh()->toWorkbenchArray(true)], '文件已保存到草稿。');
    }

    public function rewrite(Request $request, int $id): JsonResponse
    {
        $project = $this->owned($request, $id);
        $data = $request->validate([
            'source_text' => 'required|string|max:100000',
            'goal' => 'nullable|string|max:500',
            'duration' => 'nullable|integer|min:15|max:1800',
        ]);
        $result = $this->callJsonModel(
            '你是中文短视频口播编导。把输入内容改写成可直接朗读的原创口播稿。保留事实，不复制来源表达；开头快速给出钩子，句子短、口语自然、信息递进清楚，结尾给出自然行动提示。只返回 JSON：{"title":"标题","script":"完整口播稿","hook":"开头钩子","sections":[{"title":"段落名","text":"段落内容"}]}。',
            [
                '原始内容' => $data['source_text'],
                '创作目标' => $data['goal'] ?? '提炼有价值的观点，适合短视频口播',
                '目标时长秒' => $data['duration'] ?? 60,
            ],
            (int) $request->user()->id,
            '口播工作台：脚本改写',
            ['project_id' => $project->id, 'action' => 'rewrite']
        );

        $payload = $project->payload ?: [];
        $payload['source_text'] = $data['source_text'];
        $payload['final_script'] = trim((string) ($result['data']['script'] ?? ''));
        $payload['script_plan'] = $result['data'];
        $project->forceFill([
            'title' => trim((string) ($result['data']['title'] ?? '')) ?: $project->title,
            'payload' => $payload,
            'script_confirmed_at' => null,
            'current_step' => 2,
        ])->save();

        return $this->Success([
            'project' => $project->fresh()->toWorkbenchArray(true),
            'billing' => $result['billing'],
        ], '口播稿已生成，请人工确认。');
    }

    public function transcribe(Request $request, int $id): JsonResponse
    {
        $project = $this->owned($request, $id);
        $audioUrl = trim((string) data_get($project->payload, 'audio_url', ''));
        $audioPath = $this->localMediaPath($audioUrl);
        if (!$audioPath || !is_file($audioPath)) {
            return response()->json(['code' => 422, 'msg' => '请先上传或生成最终音频。'], 422);
        }
        if (trim((string) config('voice_clone.api_key', '')) === '') {
            return response()->json(['code' => 503, 'msg' => '语音转录服务暂时不可用，请联系管理员。'], 503);
        }

        try {
            $client = Http::connectTimeout((int) config('voice_clone.connect_timeout', 60))
                ->timeout((int) config('voice_clone.timeout', 300))
                ->withToken((string) config('voice_clone.api_key'));
            $proxy = trim((string) config('voice_clone.proxy', ''));
            if ($proxy !== '') {
                $client = $client->withOptions(['proxy' => $proxy]);
            }
            $response = $client
                ->attach('audio', fopen($audioPath, 'r'), basename($audioPath))
                ->post(rtrim((string) config('voice_clone.base_url', 'https://api.fish.audio'), '/').'/'.ltrim((string) env('VOICE_CLONE_ASR_PATH', '/v1/asr'), '/'), [
                    'language' => null,
                    'ignore_timestamps' => false,
                ]);
            if (!$response->successful()) {
                throw new RuntimeException('语音转录暂时未完成，请稍后重试。');
            }
        } catch (ConnectionException) {
            throw new RuntimeException('语音转录服务暂时无法连接，请稍后重试。');
        }

        $responseData = $response->json() ?: [];
        $text = trim((string) ($responseData['text'] ?? ''));
        $segments = collect($responseData['segments'] ?? [])->map(fn ($item) => [
            'text' => trim((string) ($item['text'] ?? '')),
            'start' => round((float) ($item['start'] ?? 0), 2),
            'end' => round((float) ($item['end'] ?? 0), 2),
        ])->filter(fn ($item) => $item['text'] !== '')->values()->all();
        if ($text === '') {
            return response()->json(['code' => 422, 'msg' => '未识别到可用口播内容，请检查音频。'], 422);
        }

        $payload = $project->payload ?: [];
        $payload['transcript'] = $text;
        $payload['transcript_segments'] = $segments;
        $payload['audio_duration'] = collect($segments)->max('end') ?: data_get($payload, 'audio_duration');
        $project->forceFill(['payload' => $payload, 'current_step' => 3])->save();

        return $this->Success($project->fresh()->toWorkbenchArray(true), '真实音频时间轴已生成。');
    }

    public function planMotion(Request $request, int $id): JsonResponse
    {
        $project = $this->owned($request, $id);
        $payload = $project->payload ?: [];
        $segments = $payload['transcript_segments'] ?? [];
        if (empty($segments)) {
            return response()->json(['code' => 422, 'msg' => '请先从最终音频生成真实时间轴。'], 422);
        }

        $result = $this->callJsonModel(
            '你是短视频信息动画导演。根据带时间戳的口播字幕规划少而精的网页动画卡片，动画只是辅助理解，不能遮住人物主体。优先使用 comparison、steps、number、quote、keyword、cta 六类语义模板。每张卡必须落在真实字幕时间范围内，持续 1.5-6 秒，避免连续铺满。只返回 JSON：{"cards":[{"start":0,"end":3.2,"type":"keyword","eyebrow":"栏目","title":"主标题","body":"补充说明","position":"right","accent":"cyan"}]}。',
            [
                '项目标题' => $project->title,
                '口播稿' => $payload['final_script'] ?? '',
                '真实字幕时间轴' => $segments,
            ],
            (int) $request->user()->id,
            '口播工作台：网页动画规划',
            ['project_id' => $project->id, 'action' => 'motion_plan']
        );

        $payload['motion_cards'] = array_values(array_filter((array) ($result['data']['cards'] ?? []), fn ($card) => is_array($card)));
        $project->forceFill(['payload' => $payload, 'current_step' => 4])->save();

        return $this->Success([
            'project' => $project->fresh()->toWorkbenchArray(true),
            'billing' => $result['billing'],
        ], '网页动画方案已生成，请人工确认。');
    }

    private function owned(Request $request, int $id): TalkingHeadProject
    {
        return TalkingHeadProject::query()
            ->where('user_id', (int) $request->user()->id)
            ->findOrFail($id);
    }

    private function localMediaPath(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        if (!str_starts_with($path, '/uploads/')) {
            return null;
        }

        return public_path(ltrim($path, '/'));
    }

    private function callJsonModel(string $system, array $input, int $userId, string $detail, array $meta): array
    {
        $integration = AiApiIntegration::defaultFor(AiApiIntegration::CATEGORY_CHAT);
        $apiKey = trim((string) ($integration?->api_key ?: config('ai_gateway.yunwu_api_key')));
        if ($apiKey === '') {
            throw new RuntimeException('AI 服务暂时不可用，请联系管理员。');
        }
        $model = trim((string) ($integration?->model ?: config('ai_gateway.default_chat_model', 'gpt-5.6-luna')));
        $minimumCharge = app(YunwuBilling::class)->minimumCharge('chat', $model);
        $walletBalance = (float) (UserWallet::query()->whereKey($userId)->value('balance') ?? 0);
        if ($walletBalance < $minimumCharge) {
            throw new RuntimeException('账户余额不足，请先充值。');
        }
        $url = rtrim((string) ($integration?->base_url ?: config('ai_gateway.yunwu_base_url')), '/')
            .'/'.ltrim((string) ($integration?->endpoint_path ?: '/chat/completions'), '/');

        $response = Http::connectTimeout(20)->timeout(240)->withToken($apiKey)->post($url, [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ],
            'temperature' => 0.35,
            'response_format' => ['type' => 'json_object'],
        ]);
        if (!$response->successful()) {
            throw new RuntimeException('AI 服务暂时未返回结果，请稍后重试。');
        }

        $body = $response->json() ?: [];
        $content = (string) data_get($body, 'choices.0.message.content', '');
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim($content));
        $data = json_decode((string) $content, true);
        if (!is_array($data)) {
            throw new RuntimeException('AI 返回内容不完整，请重新尝试。');
        }

        $billing = app(YunwuBilling::class)->chat($model, (array) ($body['usage'] ?? []), $body);
        $amount = max(0.01, round((float) ($billing['billable_cost'] ?? 0), 4));
        try {
            DB::transaction(function () use ($userId, $amount, $detail, $meta, $billing) {
                app(UserActions::class)->walletChange(
                    'balance',
                    $userId,
                    false,
                    $amount,
                    $detail,
                    null,
                    UserTransaction::TransactionType_workflow,
                    $meta + ['source' => 'talking_head_workbench', 'billing' => $billing],
                    Carbon::now()
                );
            });
        } catch (RunException $exception) {
            throw new RuntimeException($exception->getMessage());
        }

        return ['data' => $data, 'billing' => $billing + ['charged' => $amount]];
    }
}
