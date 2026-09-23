<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\CreativeCanvas;
use App\Models\AiGatewayModelPolicy;
use App\Models\AiApiIntegration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Services\VideoGeneration\CanvasDirectorPlanningService;

class CreativeCanvasController extends Controller
{
    public function directorPlan(Request $request, CanvasDirectorPlanningService $service)
    {
        $data = $request->validate([
            'stage' => 'required|in:script,bible,audio,shots,review,assets,prompts',
            'plan' => 'required|array',
            'plan.script' => 'required|string|min:5|max:20000',
        ]);
        try {
            return $this->Success($service->plan($request->user(), $data['stage'], $data['plan']));
        } catch (\Throwable $e) {
            $diagnostic = (string) Str::uuid();
            report($e);
            return response()->json(['code'=>502,'msg'=>"导演台本阶段规划失败；诊断编号 {$diagnostic}。当前草稿未被覆盖，也未提交媒体任务。"], 502);
        }
    }

    public function index(Request $request)
    {
        return $this->Success(['items' => CreativeCanvas::where('user_id', $request->user()->id)
            ->latest('updated_at')->get(['id', 'title', 'revision', 'updated_at'])]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['title' => 'required|string|max:120']);
        return $this->Success(CreativeCanvas::create($data + [
            'revision' => 1,
            'user_id' => $request->user()->id, 'graph' => ['nodes' => [], 'edges' => [], 'viewport' => ['x' => 0, 'y' => 0, 'zoom' => 1]],
        ]));
    }

    public function show(Request $request, int $id)
    {
        return $this->Success($this->owned($request, $id));
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'title' => 'required|string|max:120', 'revision' => 'required|integer|min:1',
            'graph' => 'required|array:nodes,edges,viewport',
            'graph.nodes' => 'present|array|max:300', 'graph.edges' => 'present|array|max:600',
            'graph.nodes.*.id' => 'required|string|max:100|distinct',
            'graph.nodes.*.type' => 'required|in:creative',
            'graph.nodes.*.position.x' => 'required|numeric', 'graph.nodes.*.position.y' => 'required|numeric',
            'graph.nodes.*.data' => 'required|array',
            'graph.nodes.*.data.kind' => 'required|in:directorConsole,storyScript,text,image,video,audio,imageGen,videoGen,upscaleGen',
            'graph.edges.*.id' => 'required|string|max:100|distinct',
            'graph.edges.*.source' => 'required|string|max:100', 'graph.edges.*.target' => 'required|string|max:100',
            'graph.viewport' => 'required|array:x,y,zoom',
            'graph.viewport.x' => 'required|numeric', 'graph.viewport.y' => 'required|numeric',
            'graph.viewport.zoom' => 'required|numeric|min:0.1|max:4',
        ]);
        abort_if(strlen(json_encode($data['graph'])) > 4000000, 422, '画布过大，请上传文件后引用，避免粘贴完整媒体数据。');
        $ids = array_column($data['graph']['nodes'], 'id');
        foreach ($data['graph']['edges'] as $edge) {
            abort_unless(in_array($edge['source'], $ids, true) && in_array($edge['target'], $ids, true) && $edge['source'] !== $edge['target'], 422, '连线引用了不存在的节点。');
        }
        return DB::transaction(function () use ($request, $id, $data) {
            $canvas = CreativeCanvas::where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($id);
            abort_if($canvas->revision !== $data['revision'], 409, '另一窗口已更新此画布，请先导出当前草稿，再重新打开。');
            $canvas->update(['title' => $data['title'], 'graph' => $data['graph'], 'revision' => $canvas->revision + 1]);
            return $this->Success($canvas);
        });
    }

    public function destroy(Request $request, int $id)
    {
        $this->owned($request, $id)->delete();

        return $this->Success(null, '画布已删除。');
    }

    public function upload(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:jpg,jpeg,png,webp,mp4,webm,mov,mp3,wav,m4a|max:102400']);
        $file = $request->file('file');
        $path = $file->store('creative-canvas/'.$request->user()->id, 'public');
        abort_unless($path, 500, '素材保存失败，请重试。');
        $urlPath = parse_url(Storage::disk('public')->url($path), PHP_URL_PATH);
        return $this->Success(['url' => $request->getSchemeAndHttpHost().$urlPath, 'name' => $file->getClientOriginalName(), 'mime' => $file->getMimeType()]);
    }

    public function fishVoiceSample(Request $request)
    {
        $validated = $request->validate(['voice_id' => 'required|string|max:160']);
        $voiceId = trim((string) $validated['voice_id']);
        $integration = AiApiIntegration::defaultFor(AiApiIntegration::CATEGORY_AUDIO);
        $baseUrl = rtrim((string) ($integration?->base_url ?: config('voice_clone.base_url')), '/');
        $apiKey = trim((string) ($integration?->api_key ?: config('voice_clone.api_key')));
        abort_if($baseUrl === '' || $apiKey === '', 422, 'Fish Audio 尚未配置。');

        $model = Http::connectTimeout(30)->timeout(90)->withToken($apiKey)->get($baseUrl.'/model/'.rawurlencode($voiceId));
        abort_unless($model->successful(), 422, '未找到该 Fish Audio 音色或无权读取。');
        $sampleUrl = collect((array) data_get($model->json(), 'samples', []))
            ->map(fn ($sample) => trim((string) ($sample['audio'] ?? '')))
            ->first(fn ($url) => $url !== '');
        abort_unless(is_string($sampleUrl) && $sampleUrl !== '', 422, '该音色没有可用的示例音频，请改为上传音频文件。');

        $sample = Http::connectTimeout(30)->timeout(120)->get($sampleUrl);
        abort_unless($sample->successful() && $sample->body() !== '', 422, 'Fish Audio 示例音频下载失败，请稍后重试。');
        $path = 'creative-canvas/'.$request->user()->id.'/fish-'.Str::lower(Str::random(12)).'.mp3';
        abort_unless(Storage::disk('public')->put($path, $sample->body()), 500, '音色示例保存失败。');
        $urlPath = parse_url(Storage::disk('public')->url($path), PHP_URL_PATH);

        return $this->Success([
            'voice_id' => $voiceId,
            'url' => $request->getSchemeAndHttpHost().$urlPath,
            'name' => (string) (data_get($model->json(), 'title') ?: 'Fish Audio 音色'),
        ]);
    }

    public function models()
    {
        $items = AiGatewayModelPolicy::where('enabled', true)->whereIn('type', ['image', 'video'])->get(['model', 'type'])->toArray();
        // The existing video workbench routes through its configured catalog, not image gateway policies.
        foreach ((array) config('ai_gateway.model_catalog', []) as $entry) {
            if (($entry['type'] ?? '') === 'video') {
                $items[] = ['model' => $entry['model'], 'type' => 'video'];
            }
        }
        return $this->Success(['items' => collect($items)->unique('model')->values(),
            'default_image' => config('ai_gateway.default_image_model'), 'default_video' => config('ai_gateway.default_video_model')]);
    }

    private function owned(Request $request, int $id): CreativeCanvas
    {
        return CreativeCanvas::where('user_id', $request->user()->id)->findOrFail($id);
    }
}
