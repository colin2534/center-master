<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\TopicRadarCandidate;
use App\Models\TopicRadarRule;
use App\Models\TopicRadarRun;
use App\Models\TopicRadarTopic;
use App\Services\TopicRadarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TopicRadarController extends Controller
{
    public function index(Request $request, TopicRadarService $service): JsonResponse
    {
        $data = $request->validate(['status' => 'nullable|in:pending,worth_following,watching,irrelevant,adopted']);

        return $this->Success($service->dashboard((int) $request->user('web')->id, $data['status'] ?? null));
    }

    public function storeRule(Request $request): JsonResponse
    {
        $data = $this->ruleData($request, true);
        $data['user_id'] = (int) $request->user('web')->id;
        $data['lookback_days'] ??= 30;

        return $this->Success(TopicRadarRule::query()->create($data), '监控主题已创建。');
    }

    public function updateRule(Request $request, int $id): JsonResponse
    {
        $rule = $this->ownedRule($request, $id);
        $rule->fill($this->ruleData($request))->save();
        $rule->increment('version');

        return $this->Success($rule->fresh(), '监控主题已更新。');
    }

    public function destroyRule(Request $request, int $id): JsonResponse
    {
        $this->ownedRule($request, $id)->delete();

        return $this->Success(['id' => $id], '监控主题已删除。');
    }

    public function scan(Request $request, TopicRadarService $service): JsonResponse
    {
        $data = $request->validate(['rule_id' => 'required|integer']);
        $rules = TopicRadarRule::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->where('enabled', true)
            ->whereKey($data['rule_id'])
            ->get();
        abort_if($rules->isEmpty(), 422, '请先创建并启用至少一个监控主题。');

        $user = $request->user('web');
        $run = $service->dispatchScan($user, collect([$rules->first()]), 'manual');
        $result = $service->runProgress($run->fresh());
        $response = $this->Success($result, '扫描任务已提交。');

        return $result['status'] === 'queued' ? $response->setStatusCode(202) : $response;
    }

    public function showRun(Request $request, int $id, TopicRadarService $service): JsonResponse
    {
        $run = TopicRadarRun::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->findOrFail($id);

        return $this->Success($service->runProgress($run));
    }

    public function retryRun(Request $request, int $id, TopicRadarService $service): JsonResponse
    {
        $data = $request->validate([
            'step_keys' => ['required', 'array', 'min:1'],
            'step_keys.*' => ['required', 'string', 'distinct'],
        ]);
        $run = TopicRadarRun::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->findOrFail($id);
        $run = $service->retryFailedSources($request->user('web'), $run, $data['step_keys']);
        $payload = $service->runProgress($run);
        $response = $this->Success($payload, '失败来源已重新排队。');

        return $payload['status'] === 'queued' ? $response->setStatusCode(202) : $response;
    }

    public function updateCandidateStatus(Request $request, int $id, TopicRadarService $service): JsonResponse
    {
        $data = $request->validate([
            'status' => 'required|in:pending,worth_following,watching,irrelevant,adopted',
            'feedback_note' => 'nullable|string|max:2000',
        ]);
        $candidate = TopicRadarCandidate::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->findOrFail($id);
        $fromStatus = $candidate->status;
        DB::transaction(function () use ($candidate, $data, $fromStatus, $request, $service) {
            $candidate->fill($data);
            $candidate->reviewed_at = now();
            $candidate->save();
            DB::table('topic_radar_feedback')->insert([
                'topic_radar_candidate_id' => $candidate->id,
                'user_id' => (int) $request->user('web')->id,
                'from_status' => $fromStatus,
                'to_status' => $candidate->status,
                'note' => $candidate->feedback_note,
                'candidate_snapshot' => json_encode($service->candidateArray($candidate), JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return $this->Success($service->candidateArray($candidate->load('rule:id,name')), '候选状态已更新。');
    }

    public function updateTopicStatus(Request $request, int $id, TopicRadarService $service): JsonResponse
    {
        $data = $request->validate([
            'status' => 'required|in:pending,worth_following,watching,irrelevant,adopted',
        ]);
        $topic = TopicRadarTopic::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->findOrFail($id);
        $topic->forceFill([
            'status' => $data['status'],
            'reviewed_at' => now(),
        ])->save();

        return $this->Success($service->topicArray($topic->load(['rule:id,name,recommended_formats', 'discoveries'])), '选题状态已更新。');
    }

    private function ownedRule(Request $request, int $id): TopicRadarRule
    {
        return TopicRadarRule::query()->where('user_id', (int) $request->user('web')->id)->findOrFail($id);
    }

    private function ruleData(Request $request, bool $creating = false): array
    {
        return $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:160'],
            'keywords' => [$creating ? 'required' : 'sometimes', 'array', 'min:1', 'max:30'],
            'keywords.*' => ['string', 'max:80'],
            'excluded_keywords' => ['nullable', 'array', 'max:30'],
            'excluded_keywords.*' => ['string', 'max:80'],
            'platforms' => ['nullable', 'array', 'max:12'],
            'platforms.*' => ['string', 'max:32'],
            'recommended_formats' => ['nullable', 'array', 'max:12'],
            'recommended_formats.*' => ['string', 'max:60'],
            'minimum_interactions' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'lookback_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
    }
}
