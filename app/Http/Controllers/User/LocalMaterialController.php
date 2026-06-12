<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\LocalMaterialLibrary;
use Illuminate\Http\Request;

class LocalMaterialController extends Controller
{
    public function index(Request $request, LocalMaterialLibrary $library)
    {
        return response()->json([
            'status' => 'success',
            'data' => $library->list($request->query()),
        ]);
    }

    public function show(string $source, string $id, LocalMaterialLibrary $library)
    {
        $detail = $library->detail($source, $id);

        if (!$detail) {
            return response()->json(['status' => 'error', 'message' => '未找到本地素材'], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => $detail,
        ]);
    }

    public function image(string $source, string $id, int $index, LocalMaterialLibrary $library)
    {
        $path = $library->imagePath($source, $id, $index);

        if (!$path) {
            abort(404);
        }

        return response()->file($path);
    }

    public function updatePath(Request $request, LocalMaterialLibrary $library)
    {
        $validated = $request->validate([
            'source' => 'required|string|in:xhs,xianyu',
            'root' => 'required|string|max:1000',
        ]);

        try {
            $data = $library->updateSourceRoot($validated['source'], $validated['root']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => $data['available'] ? '路径已保存' : '路径已保存，但当前本机未检测到该目录',
            'data' => $data,
        ]);
    }
}
