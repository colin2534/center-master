<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = Product::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->withCount('copywritingDocuments')
            ->latest('id')
            ->get();

        return $this->Success(['items' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, true);
        $data['user_id'] = (int) $request->user('web')->id;
        $product = Product::query()->create($data);

        return $this->Success($product->fresh()->loadCount('copywritingDocuments'), '商品已创建。');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $product = $this->owned($request, $id);
        $product->fill($this->validated($request))->save();

        return $this->Success($product->fresh()->loadCount('copywritingDocuments'), '商品已更新。');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $product = $this->owned($request, $id);
        if ($product->copywritingDocuments()->exists()) {
            return response()->json([
                'status' => 'fail',
                'message' => '该商品已被文案引用，请将商品设为停用，不要直接删除。',
                'data' => null,
            ], 422);
        }

        $product->delete();

        return $this->Success(['id' => $id], '商品已删除。');
    }

    private function owned(Request $request, int $id): Product
    {
        return Product::query()->where('user_id', (int) $request->user('web')->id)->findOrFail($id);
    }

    private function validated(Request $request, bool $creating = false): array
    {
        return $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'selling_points' => ['nullable', 'array', 'max:20'],
            'selling_points.*' => ['string', 'max:300'],
            'price_text' => ['nullable', 'string', 'max:160'],
            'conversion_action' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
    }
}
