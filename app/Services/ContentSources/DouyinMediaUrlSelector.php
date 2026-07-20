<?php

namespace App\Services\ContentSources;

class DouyinMediaUrlSelector
{
    public function select(array $item): ?string
    {
        $smallest = $this->selectSmallestMuxed($item) ?: $this->selectSmallest($item);
        if ($smallest) {
            return $smallest;
        }

        foreach ($this->preferredPreviewUrls($item) as $url) {
            return $url;
        }

        return null;
    }

    public function selectSmallestMuxed(array $item): ?string
    {
        $candidates = array_values(array_filter(
            $this->candidates($item),
            fn (array $candidate): bool => $this->isLikelyMuxedAudioVideo((string) ($candidate['url'] ?? ''))
        ));

        if ($candidates === []) {
            return null;
        }

        usort($candidates, function (array $a, array $b): int {
            $aScore = [$a['size'] ?? PHP_INT_MAX, $a['bit_rate'] ?? PHP_INT_MAX, $a['width'] ?? PHP_INT_MAX];
            $bScore = [$b['size'] ?? PHP_INT_MAX, $b['bit_rate'] ?? PHP_INT_MAX, $b['width'] ?? PHP_INT_MAX];

            return $aScore <=> $bScore;
        });

        return $candidates[0]['url'];
    }

    public function selectSmallest(array $item): ?string
    {
        $candidates = $this->candidates($item);

        if ($candidates === []) {
            return null;
        }

        usort($candidates, function (array $a, array $b): int {
            $aScore = [$a['size'] ?? PHP_INT_MAX, $a['bit_rate'] ?? PHP_INT_MAX, $a['width'] ?? PHP_INT_MAX];
            $bScore = [$b['size'] ?? PHP_INT_MAX, $b['bit_rate'] ?? PHP_INT_MAX, $b['width'] ?? PHP_INT_MAX];

            return $aScore <=> $bScore;
        });

        return $candidates[0]['url'];
    }

    public function preferredPreviewUrls(array $item): array
    {
        $urls = [];

        foreach (['video.play_addr_h264', 'video.play_addr'] as $path) {
            foreach ((array) data_get($item, $path.'.url_list', []) as $url) {
                if (is_string($url) && $url !== '') {
                    $urls[] = $url;
                }
            }
        }

        return array_values(array_unique($urls));
    }

    public function candidates(array $item): array
    {
        $candidates = [];

        foreach ((array) data_get($item, 'video.bit_rate', []) as $rate) {
            if (!is_array($rate)) {
                continue;
            }

            foreach ((array) data_get($rate, 'play_addr.url_list', []) as $url) {
                if (!is_string($url) || $url === '') {
                    continue;
                }

                $candidates[] = [
                    'url' => $url,
                    'size' => $this->positiveInt(data_get($rate, 'play_addr.data_size')),
                    'bit_rate' => $this->positiveInt(data_get($rate, 'bit_rate')),
                    'width' => $this->positiveInt(data_get($rate, 'play_addr.width')),
                ];
            }
        }

        foreach (['video.play_addr', 'video.play_addr_h264'] as $path) {
            $playAddr = data_get($item, $path);
            if (!is_array($playAddr)) {
                continue;
            }

            foreach ((array) data_get($playAddr, 'url_list', []) as $url) {
                if (!is_string($url) || $url === '') {
                    continue;
                }

                $candidates[] = [
                    'url' => $url,
                    'size' => $this->positiveInt(data_get($playAddr, 'data_size')),
                    'bit_rate' => null,
                    'width' => $this->positiveInt(data_get($playAddr, 'width')),
                ];
            }
        }

        return $this->dedupe($candidates);
    }

    private function positiveInt(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function dedupe(array $candidates): array
    {
        $seen = [];

        return array_values(array_filter($candidates, function (array $candidate) use (&$seen): bool {
            $url = $candidate['url'] ?? null;
            if (!is_string($url) || $url === '' || isset($seen[$url])) {
                return false;
            }

            $seen[$url] = true;
            return true;
        }));
    }

    private function isLikelyMuxedAudioVideo(string $url): bool
    {
        if ($url === '') {
            return false;
        }

        if (str_contains($url, '/media-video-')) {
            return false;
        }

        if (str_contains($url, '/aweme/v1/play/dash/')) {
            return false;
        }

        $query = parse_url($url, PHP_URL_QUERY);
        parse_str(is_string($query) ? $query : '', $params);

        return !isset($params['cs']) || (string) $params['cs'] === '0';
    }
}
