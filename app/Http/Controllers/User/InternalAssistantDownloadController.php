<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;

class InternalAssistantDownloadController extends Controller
{
    private const PACKAGES = [
        'xhs' => ['name' => '小红书助手内部版', 'file' => 'jingbei-xhs-internal-v1.0.0.zip'],
        'goofish' => ['name' => '闲鱼助手内部版', 'file' => 'jingbei-goofish-internal-v1.0.0.zip'],
    ];

    private function allowed(): bool
    {
        return Auth::guard('web')->check();
    }

    public function index()
    {
        $allowed = $this->allowed();
        $packages = [];
        if ($allowed) {
            foreach (self::PACKAGES as $key => $package) {
                $packages[$key] = [
                    'name' => $package['name'],
                    'available' => is_file($this->path($package['file'])),
                    'url' => "/user/internal-assistants/{$key}/download",
                ];
            }
        }

        return response()->json(['can_download' => $allowed, 'packages' => $packages]);
    }

    public function download(string $package)
    {
        abort_unless($this->allowed(), 403);
        abort_unless(isset(self::PACKAGES[$package]), 404);
        $filename = self::PACKAGES[$package]['file'];
        $path = $this->path($filename);
        abort_unless(is_file($path), 404, '安装包暂未就绪');

        return response()->download($path, $filename, ['Cache-Control' => 'private, no-store']);
    }

    private function path(string $filename): string
    {
        return config('internal_assistants.directory', storage_path('app/private/internal-assistants')).DIRECTORY_SEPARATOR.$filename;
    }
}
