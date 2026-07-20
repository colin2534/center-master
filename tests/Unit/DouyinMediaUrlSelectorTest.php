<?php

namespace Tests\Unit;

use App\Services\ContentSources\DouyinMediaUrlSelector;
use PHPUnit\Framework\TestCase;

class DouyinMediaUrlSelectorTest extends TestCase
{
    public function test_prefers_smallest_muxed_address_for_preview_workflows(): void
    {
        $selector = new DouyinMediaUrlSelector();

        $url = $selector->select([
            'video' => [
                'play_addr' => [
                    'data_size' => 20_000_000,
                    'url_list' => ['https://example.test/top.mp4'],
                ],
                'bit_rate' => [
                    [
                        'bit_rate' => 1_500_000,
                        'play_addr' => [
                            'data_size' => 15_000_000,
                            'url_list' => ['https://example.test/720.mp4'],
                        ],
                    ],
                    [
                        'bit_rate' => 450_000,
                        'play_addr' => [
                            'data_size' => 4_500_000,
                            'url_list' => ['https://example.test/media-video-hvc1/540.mp4?cs=4'],
                        ],
                    ],
                    [
                        'bit_rate' => 500_000,
                        'play_addr' => [
                            'data_size' => 5_000_000,
                            'url_list' => ['https://www.douyin.com/aweme/v1/play/dash/?video_id=1&cs=0'],
                        ],
                    ],
                    [
                        'bit_rate' => 800_000,
                        'play_addr' => [
                            'data_size' => 8_000_000,
                            'url_list' => ['https://example.test/540-muxed.mp4?cs=0'],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertSame('https://example.test/540-muxed.mp4?cs=0', $url);
    }

    public function test_can_select_smallest_embedded_bitrate_url_as_fallback(): void
    {
        $selector = new DouyinMediaUrlSelector();

        $url = $selector->selectSmallest([
            'video' => [
                'bit_rate' => [
                    [
                        'bit_rate' => 1_500_000,
                        'play_addr' => [
                            'data_size' => 15_000_000,
                            'url_list' => ['https://example.test/720.mp4'],
                        ],
                    ],
                    [
                        'bit_rate' => 450_000,
                        'play_addr' => [
                            'data_size' => 4_500_000,
                            'url_list' => ['https://example.test/540.mp4'],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertSame('https://example.test/540.mp4', $url);
    }

    public function test_falls_back_to_top_level_play_address(): void
    {
        $selector = new DouyinMediaUrlSelector();

        $url = $selector->select([
            'video' => [
                'play_addr_h264' => [
                    'data_size' => 10_000_000,
                    'url_list' => ['https://example.test/fallback.mp4'],
                ],
            ],
        ]);

        $this->assertSame('https://example.test/fallback.mp4', $url);
    }
}
