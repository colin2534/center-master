<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AiGatewayModelPolicy;
use App\Models\ContentMaterial;
use App\Models\CopywritingDocument;
use App\Models\Product;
use App\Models\UserPersonalInfo;
use App\Services\Copywriting\CopywritingGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CopywritingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = CopywritingDocument::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->with(['product:id,name', 'materials:id,title,source_platform']);

        if ($keyword = $request->string('q')->trim()->value()) {
            $query->where(fn ($builder) => $builder->where('title', 'like', "%{$keyword}%")->orWhere('content', 'like', "%{$keyword}%"));
        }
        if ($platform = $request->string('platform')->trim()->value()) $query->where('platform', $platform);
        if ($category = $request->string('category')->trim()->value()) $query->where('category', $category);
        if ($mode = $request->string('generation_mode')->trim()->value()) $query->where('generation_mode', $mode);
        if ($status = $request->string('status')->trim()->value()) {
            abort_unless(in_array($status, ['draft', 'library'], true), 422, '文案状态参数无效。');
            $query->where('status', $status);
        }

        $items = $query->latest('id')->paginate(min(max((int) $request->input('per_page', 20), 1), 100));
        $base = CopywritingDocument::query()->where('user_id', (int) $request->user('web')->id);

        return $this->Success([
            'items' => collect($items->items())->map(fn (CopywritingDocument $item) => $this->documentArray($item))->values(),
            'pagination' => ['current_page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total()],
            'summary' => [
                'total' => (clone $base)->count(),
                'ai' => (clone $base)->where('generation_mode', 'ai_rewrite')->count(),
                'direct' => (clone $base)->where('generation_mode', 'direct')->count(),
                'draft' => (clone $base)->where('status', 'draft')->count(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->Success($this->documentArray($this->owned($request, $id)->load(['product', 'materials'])));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateDocument($request);
        $materials = $this->ownedMaterials($request, $data['material_ids'] ?? []);
        $product = $this->ownedProduct($request, $data['product_id'] ?? null);
        $assets = $this->ownedAssets($request, $data['knowledge_asset_ids'] ?? []);
        $document = $this->persist($request, $data + [
            'generation_mode' => $data['generation_mode'] ?? 'manual',
            'product_id' => $product?->id,
            'knowledge_asset_ids' => $assets->pluck('id')->all(),
            'source_content_snapshot' => $this->snapshots($materials),
        ], $materials);

        return $this->Success($this->documentArray($document), '文案已保存。');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $document = $this->owned($request, $id);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:500'],
            'content' => ['sometimes', 'string', 'max:100000'],
            'platform' => ['sometimes', 'string', 'max:32'],
            'category' => ['nullable', 'string', 'max:80'],
            'status' => ['sometimes', 'in:draft,library'],
        ]);
        $document->fill($data)->save();

        return $this->Success($this->documentArray($document->fresh()->load(['product', 'materials'])), '文案已更新。');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->owned($request, $id)->delete();
        return $this->Success(['id' => $id], '文案已删除。');
    }

    public function directImport(Request $request): JsonResponse
    {
        $data = $request->validate(['material_id' => ['required', 'integer']]);
        $material = $this->ownedMaterials($request, [(int) $data['material_id']])->first();
        $existing = CopywritingDocument::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->where('generation_mode', 'direct')
            ->whereHas('materials', fn ($query) => $query->where('content_materials.id', $material->id))
            ->first();
        if ($existing) {
            return $this->Success(['document' => $this->documentArray($existing->load(['product', 'materials'])), 'reused' => true], '该素材已经进入文案库。');
        }

        $content = trim((string) ($material->cleaned_text ?: ($material->transcript ?: $material->original_text)));
        if ($content === '') {
            return response()->json(['status' => 'fail', 'message' => '该素材没有可用的转录或正文，暂时不能直接入文案库。', 'data' => null], 422);
        }

        $document = $this->persist($request, [
            'title' => $material->title ?: '未命名文案',
            'content' => $content,
            'platform' => $material->source_platform ?: 'unlimited',
            'generation_mode' => 'direct',
            'status' => 'library',
            'source_content_snapshot' => $this->snapshots(collect([$material])),
        ], collect([$material]));

        return $this->Success(['document' => $this->documentArray($document), 'reused' => false], '文案已直接入库。');
    }

    public function generate(Request $request, CopywritingGenerationService $service): JsonResponse
    {
        $data = $request->validate([
            'material_ids' => ['required', 'array', 'min:1', 'max:5'],
            'material_ids.*' => ['integer'],
            'knowledge_asset_ids' => ['nullable', 'array', 'max:10'],
            'knowledge_asset_ids.*' => ['integer'],
            'product_id' => ['nullable', 'integer'],
            'platform' => ['required', 'string', 'max:32'],
            'category' => ['nullable', 'string', 'max:80'],
            'target_length' => ['nullable', 'integer', 'min:50', 'max:10000'],
            'model' => ['required', 'string', 'max:160'],
            'generation_instruction' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->assertAllowedModel($data['model']);
        $materials = $this->ownedMaterials($request, $data['material_ids']);
        $assets = $this->ownedAssets($request, $data['knowledge_asset_ids'] ?? []);
        $product = $this->ownedProduct($request, $data['product_id'] ?? null);

        try {
            $generated = $service->generate($request->user('web'), $materials->all(), [
                'knowledge_assets' => $assets->all(), 'product' => $product,
            ], $data['model'], [
                'platform' => $data['platform'], 'category' => $data['category'] ?? null,
                'target_length' => $data['target_length'] ?? null,
                'instruction' => $data['generation_instruction'] ?? null,
            ]);
        } catch (RuntimeException $exception) {
            return response()->json(['status' => 'fail', 'message' => $exception->getMessage(), 'data' => null], 422);
        }

        $document = $this->persist($request, $data + [
            'title' => $generated['title'], 'content' => $generated['content'],
            'generation_mode' => 'ai_rewrite', 'status' => 'draft',
            'product_id' => $product?->id, 'knowledge_asset_ids' => $assets->pluck('id')->all(),
            'source_content_snapshot' => $this->snapshots($materials),
            'metadata' => ['billing' => $generated['billing'] ?? []],
        ], $materials);

        return $this->Success($this->documentArray($document), '文案已生成，请审核修改后确认入库。');
    }

    public function options(Request $request): JsonResponse
    {
        $userId = (int) $request->user('web')->id;
        app(\App\Services\Workflow\DefaultProductAssets::class)->ensureFor($userId);
        return $this->Success([
            'materials' => ContentMaterial::query()->where('user_id', $userId)->where('status', 'library')->latest('id')->limit(200)->get()->map(fn ($item) => [
                'id' => $item->id, 'title' => $item->title, 'platform' => $item->source_platform,
                'content' => $item->cleaned_text ?: ($item->transcript ?: $item->original_text),
            ])->values(),
            'products' => Product::query()->where('user_id', $userId)->where('status', 'active')->latest('id')->get(),
            'knowledge_assets' => UserPersonalInfo::query()->where('user_id', $userId)->latest('id')->get(['id', 'type', 'title', 'content']),
            'models' => $this->availableModels(),
        ]);
    }

    private function persist(Request $request, array $data, $materials): CopywritingDocument
    {
        return DB::transaction(function () use ($request, $data, $materials) {
            $document = CopywritingDocument::query()->create(collect($data)->only((new CopywritingDocument())->getFillable())->all() + [
                'user_id' => (int) $request->user('web')->id,
            ]);
            $attach = [];
            foreach ($materials->values() as $position => $material) $attach[$material->id] = ['position' => $position];
            if ($attach !== []) $document->materials()->attach($attach);
            return $document->fresh()->load(['product', 'materials']);
        });
    }

    private function owned(Request $request, int $id): CopywritingDocument
    {
        return CopywritingDocument::query()->where('user_id', (int) $request->user('web')->id)->findOrFail($id);
    }

    private function ownedMaterials(Request $request, array $ids)
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $items = ContentMaterial::query()->where('user_id', (int) $request->user('web')->id)->where('status', 'library')->whereIn('id', $ids)->get()->keyBy('id');
        if ($items->count() !== count($ids)) abort(422, '部分来源素材不存在或尚未审核入库。');
        return collect($ids)->map(fn ($id) => $items->get($id));
    }

    private function ownedProduct(Request $request, mixed $id): ?Product
    {
        return $id ? Product::query()->where('user_id', (int) $request->user('web')->id)->findOrFail((int) $id) : null;
    }

    private function ownedAssets(Request $request, array $ids)
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $items = UserPersonalInfo::query()->where('user_id', (int) $request->user('web')->id)->whereIn('id', $ids)->get()->keyBy('id');
        if ($items->count() !== count($ids)) abort(422, '部分知识资产不存在。');
        return collect($ids)->map(fn ($id) => $items->get($id));
    }

    private function snapshots($materials): array
    {
        return $materials->map(fn (ContentMaterial $item) => [
            'material_id' => $item->id, 'title' => $item->title,
            'content' => $item->cleaned_text ?: ($item->transcript ?: $item->original_text),
        ])->values()->all();
    }

    private function validateDocument(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:500'], 'content' => ['required', 'string', 'max:100000'],
            'material_ids' => ['nullable', 'array', 'max:5'], 'material_ids.*' => ['integer'],
            'knowledge_asset_ids' => ['nullable', 'array', 'max:10'], 'knowledge_asset_ids.*' => ['integer'],
            'product_id' => ['nullable', 'integer'], 'platform' => ['nullable', 'string', 'max:32'],
            'category' => ['nullable', 'string', 'max:80'], 'target_length' => ['nullable', 'integer', 'min:1'],
            'generation_mode' => ['nullable', 'in:manual,direct,ai_rewrite'], 'status' => ['nullable', 'in:draft,library'],
        ]);
    }

    private function availableModels(): array
    {
        $catalog = collect((array) \App\Services\AiGateway\AiCategoryCatalog::models())->filter(fn ($item) => ($item['visible'] ?? false) && ($item['type'] ?? 'chat') === 'chat')->values();
        $policies = AiGatewayModelPolicy::query()->whereIn('model', $catalog->pluck('model'))->get()->keyBy('model');
        return $catalog->map(fn ($item) => [
            'model' => $item['model'], 'label' => $item['label'] ?? $item['model'], 'description' => $item['description'] ?? '',
            'default' => (bool) ($item['default'] ?? false), 'request_price' => (float) ($policies->get($item['model'])?->request_price ?? $item['request_price'] ?? 0),
        ])->all();
    }

    private function assertAllowedModel(string $model): void
    {
        if (!collect($this->availableModels())->contains(fn ($item) => $item['model'] === $model)) abort(422, '所选文本模型当前不可用。');
    }

    private function documentArray(CopywritingDocument $document): array
    {
        $document->loadMissing(['product:id,name', 'materials:id,title,source_platform']);
        return [
            'id' => $document->id, 'title' => $document->title, 'content' => $document->content,
            'platform' => $document->platform, 'category' => $document->category, 'target_length' => $document->target_length,
            'generation_mode' => $document->generation_mode, 'model' => $document->model,
            'generation_instruction' => $document->generation_instruction, 'status' => $document->status,
            'product' => $document->product, 'knowledge_asset_ids' => $document->knowledge_asset_ids ?: [],
            'materials' => $document->materials, 'source_content_snapshot' => $document->source_content_snapshot ?: [],
            'created_at' => $document->created_at?->timezone(config('app.local_timezone', 'Asia/Shanghai'))->toDateTimeString(),
            'updated_at' => $document->updated_at?->timezone(config('app.local_timezone', 'Asia/Shanghai'))->toDateTimeString(),
        ];
    }
}
