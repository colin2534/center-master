<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SocialAccountController extends Controller
{
    private const PLATFORMS = ['douyin', 'xiaohongshu', 'kuaishou', 'bilibili'];

    public function index(Request $request): JsonResponse
    {
        $items = SocialAccount::query()->where('user_id', (int) $request->user()->id)
            ->orderByDesc('enabled')->orderBy('platform')->orderBy('display_name')->get()
            ->map(fn (SocialAccount $account) => $this->serialize($account));

        return $this->Success(['items' => $items, 'cli' => ['command' => config('services.social_auto_upload.command', 'sau')]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['user_id'] = (int) $request->user()->id;
        $data['account_name'] = $this->normalizeAccountName($data['account_name']);
        return $this->Success($this->serialize(SocialAccount::query()->create($data)), '账号已加入中控台。');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $account = $this->owned($request, $id);
        $data = $this->validated($request, true);
        if (array_key_exists('account_name', $data)) $data['account_name'] = $this->normalizeAccountName($data['account_name']);
        $account->fill($data)->save();
        return $this->Success($this->serialize($account->fresh()), '账号资料已更新。');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->owned($request, $id)->delete();
        return $this->Success(['id' => $id], '账号已从中控台移除。');
    }

    public function command(Request $request, int $id): JsonResponse
    {
        $account = $this->owned($request, $id);
        $data = $request->validate(['action' => 'required|in:login,check,publish', 'file' => 'nullable|string|max:2000', 'title' => 'nullable|string|max:200', 'description' => 'nullable|string|max:2000', 'tags' => 'nullable|string|max:500']);
        $base = trim((string) config('services.social_auto_upload.command', 'sau')) ?: 'sau';
        $command = $base.' '.$account->platform.' '.$data['action'].' --account '.$this->quote($account->account_name);
        if ($data['action'] === 'publish') {
            abort_unless(filled($data['file'] ?? null), 422, '请先填写本机视频文件路径。');
            $command = $base.' '.$account->platform.' upload-video --account '.$this->quote($account->account_name).' --file '.$this->quote((string) $data['file']).' --title '.$this->quote((string) ($data['title'] ?? ''));
            if (filled($data['description'] ?? null)) $command .= ' --desc '.$this->quote((string) $data['description']);
            if (filled($data['tags'] ?? null)) $command .= ' --tags '.$this->quote((string) $data['tags']);
        }
        return $this->Success(['command' => $command]);
    }

    public function markPublished(Request $request, int $id): JsonResponse
    {
        $account = $this->owned($request, $id);
        $data = $request->validate(['published_at' => 'nullable|date']);
        $account->forceFill(['last_published_at' => $data['published_at'] ?? now()])->save();
        return $this->Success($this->serialize($account->fresh()), '最近发布时间已记录。');
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $sometimes = $partial ? 'sometimes|' : '';
        return $request->validate([
            'platform' => $sometimes.'required|in:'.implode(',', self::PLATFORMS), 'account_name' => $sometimes.'required|string|max:80', 'display_name' => $sometimes.'required|string|max:120',
            'phone_alias' => 'nullable|string|max:40', 'homepage_url' => 'nullable|url|max:1000', 'positioning' => 'nullable|string|max:500',
            'login_status' => $sometimes.'in:unchecked,valid,expired,verification_required', 'last_published_at' => 'nullable|date', 'notes' => 'nullable|string|max:5000', 'enabled' => 'sometimes|boolean',
        ]);
    }

    private function owned(Request $request, int $id): SocialAccount
    {
        return SocialAccount::query()->where('user_id', (int) $request->user()->id)->findOrFail($id);
    }

    private function normalizeAccountName(string $value): string
    {
        $value = Str::lower(trim($value));
        abort_unless((bool) preg_match('/^[a-z0-9][a-z0-9_-]{1,79}$/', $value), 422, '本地账号标识只能使用小写字母、数字、下划线和短横线。');
        return $value;
    }

    private function quote(string $value): string { return '"'.str_replace('"', '\\"', $value).'"'; }

    private function serialize(SocialAccount $account): array
    {
        $days = $account->last_published_at ? $account->last_published_at->startOfDay()->diffInDays(now()->startOfDay()) : null;
        return [...$account->only(['id', 'platform', 'account_name', 'display_name', 'phone_alias', 'homepage_url', 'positioning', 'login_status', 'notes', 'enabled']), 'last_checked_at' => $account->last_checked_at?->toDateTimeString(), 'last_published_at' => $account->last_published_at?->toDateTimeString(), 'days_since_publish' => $days, 'created_at' => $account->created_at?->toDateTimeString(), 'updated_at' => $account->updated_at?->toDateTimeString()];
    }
}
