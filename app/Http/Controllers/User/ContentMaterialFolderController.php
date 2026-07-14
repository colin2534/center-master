<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\ContentMaterialFolder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContentMaterialFolderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = ContentMaterialFolder::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->withCount(['materials', 'sources'])
            ->orderBy('name')
            ->get()
            ->map(fn (ContentMaterialFolder $folder) => $this->folderArray($folder));

        return $this->Success(['items' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'color' => 'nullable|string|max:24']);
        $folder = ContentMaterialFolder::query()->create([
            'user_id' => (int) $request->user('web')->id,
            'name' => trim($data['name']),
            'color' => $data['color'] ?? 'slate',
        ]);
        return $this->Success($this->folderArray($folder), '分类文件夹已创建。');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $folder = $this->ownedFolder($request, $id);
        $data = $request->validate(['name' => 'sometimes|string|max:100', 'color' => 'sometimes|string|max:24']);
        $folder->update($data);
        return $this->Success($this->folderArray($folder->fresh()), '分类文件夹已更新。');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $folder = $this->ownedFolder($request, $id);
        $folder->materials()->update(['folder_id' => null]);
        $folder->sources()->update(['folder_id' => null]);
        $folder->delete();
        return $this->Success(['id' => $id], '分类文件夹已删除。');
    }

    private function ownedFolder(Request $request, int $id): ContentMaterialFolder
    {
        return ContentMaterialFolder::query()->where('user_id', (int) $request->user('web')->id)->findOrFail($id);
    }

    private function folderArray(ContentMaterialFolder $folder): array
    {
        return [
            'id' => $folder->id,
            'name' => $folder->name,
            'color' => $folder->color,
            'materials_count' => $folder->materials_count ?? $folder->materials()->count(),
            'sources_count' => $folder->sources_count ?? $folder->sources()->count(),
        ];
    }
}
