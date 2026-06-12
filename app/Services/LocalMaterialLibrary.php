<?php

namespace App\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class LocalMaterialLibrary
{
    public function updateSourceRoot(string $source, string $root): array
    {
        $source = trim($source);
        $root = rtrim(str_replace('\\', '/', trim($root)), '/');
        $sources = (array) config('center.local_materials.sources', []);

        if (!isset($sources[$source])) {
            throw new \InvalidArgumentException('不支持的素材来源');
        }

        if ($root === '') {
            throw new \InvalidArgumentException('路径不能为空');
        }

        $path = $this->machinePathConfigPath();
        $data = [];

        if (is_file($path)) {
            $existing = json_decode((string) file_get_contents($path), true);
            if (is_array($existing)) {
                $data = $existing;
            }
        }

        $data[$source] = $root;

        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT).PHP_EOL);

        return [
            'source' => $source,
            'root' => $root,
            'path_config' => $path,
            'available' => is_dir($root),
        ];
    }

    public function list(array $filters = []): array
    {
        $source = (string) ($filters['source'] ?? 'all');
        $query = trim((string) ($filters['q'] ?? ''));
        $project = trim((string) ($filters['project'] ?? ''));
        $type = (string) ($filters['type'] ?? 'all');
        $limit = min(max((int) ($filters['limit'] ?? 240), 1), 500);

        $items = [];
        $sources = $this->sources();

        foreach ($sources as $key => $config) {
            if ($source !== 'all' && $source !== $key) {
                continue;
            }

            $items = array_merge($items, $this->scanDrafts($key, $config));

            if ($key === 'xhs') {
                $items = array_merge($items, $this->scanCandidatePools($key, $config));
            }
        }

        $items = array_values(array_filter($items, function (array $item) use ($query, $project, $type) {
            if ($type !== 'all' && ($item['material_type'] ?? '') !== $type) {
                return false;
            }

            if ($project !== '' && ($item['project_id'] ?? '') !== $project) {
                return false;
            }

            if ($query === '') {
                return true;
            }

            $haystack = mb_strtolower(implode(' ', [
                $item['title'] ?? '',
                $item['description'] ?? '',
                $item['author'] ?? '',
                implode(' ', $item['tags'] ?? []),
                $item['keyword'] ?? '',
            ]));

            return str_contains($haystack, mb_strtolower($query));
        }));

        usort($items, function (array $a, array $b) {
            $aTime = strtotime((string) ($a['updated_at'] ?? $a['created_at'] ?? '')) ?: 0;
            $bTime = strtotime((string) ($b['updated_at'] ?? $b['created_at'] ?? '')) ?: 0;

            if ($aTime === $bTime) {
                return ((int) ($b['score'] ?? 0)) <=> ((int) ($a['score'] ?? 0));
            }

            return $bTime <=> $aTime;
        });

        $sourceMeta = $this->sourceMeta();
        foreach ($sourceMeta as &$meta) {
            $meta['count'] = count(array_filter($items, fn (array $item) => ($item['source'] ?? '') === $meta['id']));
        }
        unset($meta);

        return [
            'sources' => $sourceMeta,
            'total' => count($items),
            'items' => array_slice($items, 0, $limit),
        ];
    }

    public function detail(string $source, string $id): ?array
    {
        $config = $this->sources()[$source] ?? null;
        if (!$config) {
            return null;
        }

        if (str_starts_with($id, 'candidate__')) {
            return $this->candidateDetail($source, $config, $id);
        }

        $draft = $this->readDraft($config, $id);
        if (!$draft) {
            return null;
        }

        $item = $this->normalizeDraft($source, $config, $draft, dirname($this->draftPath($config, $id)));
        $item['raw'] = $draft;
        $item['images'] = $this->normalizeImages($source, $id, $draft['images'] ?? []);

        return $item;
    }

    public function imagePath(string $source, string $id, int $index): ?string
    {
        $config = $this->sources()[$source] ?? null;
        if (!$config || str_starts_with($id, 'candidate__')) {
            return null;
        }

        $draft = $this->readDraft($config, $id);
        $image = $draft['images'][$index] ?? null;
        if (!is_array($image)) {
            return null;
        }

        $relative = (string) ($image['path'] ?? '');
        if ($relative === '') {
            return null;
        }

        $path = $this->joinPath((string) $config['root'], $relative);
        $root = realpath((string) $config['root']);
        $real = realpath($path);

        if (!$root || !$real || !str_starts_with($real, $root)) {
            return null;
        }

        return is_file($real) ? $real : null;
    }

    private function scanDrafts(string $source, array $config): array
    {
        $draftRoot = $this->joinPath((string) $config['root'], '/data/drafts');
        if (!is_dir($draftRoot)) {
            return [];
        }

        $items = [];
        foreach (glob($draftRoot.'/*/draft.json') ?: [] as $file) {
            $draft = $this->readJson($file);
            if (!$draft) {
                continue;
            }

            $items[] = $this->normalizeDraft($source, $config, $draft, dirname($file));
        }

        return $items;
    }

    private function scanCandidatePools(string $source, array $config): array
    {
        $poolRoot = $this->joinPath((string) $config['root'], '/data/candidate_pools');
        if (!is_dir($poolRoot)) {
            return [];
        }

        $items = [];
        foreach (glob($poolRoot.'/*/pool.json') ?: [] as $file) {
            $pool = $this->readJson($file);
            if (!$pool || !is_array($pool['candidates'] ?? null)) {
                continue;
            }

            foreach ($pool['candidates'] as $index => $candidate) {
                if (!is_array($candidate)) {
                    continue;
                }

                $items[] = $this->normalizeCandidate($source, $pool, $candidate, (int) $index, $file);
            }
        }

        return $items;
    }

    private function normalizeDraft(string $source, array $config, array $draft, string $dir): array
    {
        $id = (string) ($draft['id'] ?? basename($dir));
        $images = is_array($draft['images'] ?? null) ? $draft['images'] : [];
        $firstImage = $images[0] ?? [];

        return [
            'id' => $id,
            'source' => $source,
            'source_name' => (string) ($config['name'] ?? $source),
            'platform' => (string) ($draft['platform'] ?? $config['platform'] ?? $source),
            'material_type' => 'draft',
            'title' => trim((string) ($draft['title'] ?? '未命名素材')),
            'description' => trim((string) ($draft['description'] ?? '')),
            'author' => trim((string) ($draft['author'] ?? '')),
            'tags' => is_array($draft['tags'] ?? null) ? array_values($draft['tags']) : [],
            'metrics' => is_array($draft['metrics'] ?? null) ? $draft['metrics'] : [],
            'score' => $draft['candidate_score'] ?? Arr::get($draft, 'source_candidate.score'),
            'score_detail' => Arr::get($draft, 'source_candidate.score_detail', []),
            'project_id' => (string) ($draft['project_id'] ?? Arr::get($draft, 'source_candidate.project_id', '')),
            'project_name' => (string) ($draft['project_name'] ?? ''),
            'keyword' => (string) ($draft['keyword'] ?? ''),
            'source_url' => (string) ($draft['source_url'] ?? ''),
            'created_at' => (string) ($draft['created_at'] ?? ''),
            'updated_at' => (string) ($draft['updated_at'] ?? ''),
            'image_count' => count($images),
            'cover_url' => (string) ($firstImage['used_url'] ?? $firstImage['original_url'] ?? ''),
            'image_url' => count($images) > 0 ? "/user/local-materials/{$source}/{$id}/image/0" : '',
            'raw_path' => $this->joinPath($dir, 'draft.json'),
            'summary' => Str::limit(trim((string) ($draft['description'] ?? '')), 180),
        ];
    }

    private function normalizeCandidate(string $source, array $pool, array $candidate, int $index, string $file): array
    {
        $poolId = (string) ($pool['id'] ?? basename(dirname($file)));
        $id = "candidate__{$poolId}__{$index}";

        return [
            'id' => $id,
            'source' => $source,
            'source_name' => '小红书候选池',
            'platform' => 'xhs',
            'material_type' => 'candidate',
            'title' => trim((string) ($candidate['title'] ?? '未命名候选')),
            'description' => trim((string) ($candidate['description'] ?? $candidate['comment_text'] ?? '')),
            'author' => trim((string) ($candidate['author'] ?? '')),
            'tags' => [],
            'metrics' => is_array($candidate['metrics'] ?? null) ? $candidate['metrics'] : [],
            'score' => $candidate['score'] ?? null,
            'score_detail' => is_array($candidate['score_detail'] ?? null) ? $candidate['score_detail'] : [],
            'project_id' => (string) ($pool['project_id'] ?? ''),
            'project_name' => (string) ($pool['project_name'] ?? ''),
            'keyword' => rawurldecode((string) ($pool['keyword'] ?? '')),
            'source_url' => (string) ($candidate['url'] ?? $pool['source_url'] ?? ''),
            'created_at' => (string) ($pool['created_at'] ?? ''),
            'updated_at' => (string) ($pool['updated_at'] ?? ''),
            'image_count' => !empty($candidate['cover_url']) ? 1 : 0,
            'cover_url' => (string) ($candidate['cover_url'] ?? ''),
            'image_url' => (string) ($candidate['cover_url'] ?? ''),
            'raw_path' => $file,
            'summary' => Str::limit(trim((string) ($candidate['description'] ?? '')), 180),
            'status' => (string) ($candidate['status'] ?? ''),
        ];
    }

    private function candidateDetail(string $source, array $config, string $id): ?array
    {
        $parts = explode('__', $id);
        if (count($parts) < 3) {
            return null;
        }

        $poolId = $parts[1];
        $index = (int) $parts[2];
        $file = $this->joinPath((string) $config['root'], "/data/candidate_pools/{$poolId}/pool.json");
        $pool = $this->readJson($file);
        $candidate = $pool['candidates'][$index] ?? null;
        if (!$pool || !is_array($candidate)) {
            return null;
        }

        $item = $this->normalizeCandidate($source, $pool, $candidate, $index, $file);
        $item['raw'] = $candidate;
        $item['pool'] = Arr::only($pool, ['id', 'keyword', 'project_id', 'project_name', 'scoring_formula', 'min_total_score']);
        $item['images'] = !empty($candidate['cover_url']) ? [[
            'id' => 'cover',
            'kind' => 'cover',
            'url' => (string) $candidate['cover_url'],
            'original_url' => (string) $candidate['cover_url'],
        ]] : [];

        return $item;
    }

    private function normalizeImages(string $source, string $id, array $images): array
    {
        return array_values(array_map(function (array $image, int $index) use ($source, $id) {
            return [
                'id' => (string) ($image['id'] ?? "image_{$index}"),
                'kind' => (string) ($image['kind'] ?? 'original'),
                'url' => !empty($image['path']) ? "/user/local-materials/{$source}/{$id}/image/{$index}" : (string) ($image['used_url'] ?? $image['original_url'] ?? ''),
                'original_url' => (string) ($image['original_url'] ?? ''),
                'used_url' => (string) ($image['used_url'] ?? ''),
                'path' => (string) ($image['path'] ?? ''),
            ];
        }, $images, array_keys($images)));
    }

    private function readDraft(array $config, string $id): ?array
    {
        return $this->readJson($this->draftPath($config, $id));
    }

    private function draftPath(array $config, string $id): string
    {
        return $this->joinPath((string) $config['root'], "/data/drafts/{$id}/draft.json");
    }

    private function readJson(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    private function sources(): array
    {
        $sources = (array) config('center.local_materials.sources', []);
        $overrides = $this->machinePathOverrides();

        foreach ($overrides as $key => $root) {
            if (isset($sources[$key]) && is_string($root) && trim($root) !== '') {
                $sources[$key]['root'] = trim($root);
                $sources[$key]['root_source'] = 'local_machine_config';
            }
        }

        return $sources;
    }

    private function sourceMeta(): array
    {
        $pathConfig = $this->machinePathConfigPath();

        return collect($this->sources())->map(fn ($config, $key) => [
            'id' => $key,
            'name' => $config['name'] ?? $key,
            'platform' => $config['platform'] ?? $key,
            'root' => $config['root'] ?? '',
            'root_source' => $config['root_source'] ?? 'app_config',
            'path_config' => $pathConfig,
            'available' => is_dir((string) ($config['root'] ?? '')),
        ])->values()->all();
    }

    private function machinePathOverrides(): array
    {
        $path = $this->machinePathConfigPath();
        if (!is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            return [];
        }

        return [
            'xhs' => $data['xhs'] ?? $data['xhs_root'] ?? null,
            'xianyu' => $data['xianyu'] ?? $data['xianyu_root'] ?? null,
        ];
    }

    private function machinePathConfigPath(): string
    {
        $base = getenv('LOCALAPPDATA') ?: ($_SERVER['LOCALAPPDATA'] ?? storage_path('app/local-machine'));

        return rtrim(str_replace('\\', '/', $base), '/').'/Gemsbaby/media-workbench/local-materials.json';
    }

    private function joinPath(string $root, string $path): string
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $path = str_replace('\\', '/', $path);

        return $root.'/'.ltrim($path, '/');
    }
}
