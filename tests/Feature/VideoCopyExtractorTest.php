<?php

namespace Tests\Feature;

use App\Models\ContentMaterial;
use App\Models\User;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use App\Support\BackgroundArtisan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class VideoCopyExtractorTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_parses_a_douyin_link_and_starts_transcription(): void
    {
        config()->set('services.tikhub.api_key', 'test-key');
        config()->set('services.tikhub.base_url', 'https://example.test');

        Http::fake([
            'example.test/api/v1/hybrid/video_data*' => Http::response([
                'code' => 200,
                'data' => ['data' => ['aweme_detail' => $this->douyinPayload()]],
            ]),
        ]);

        $background = new class extends BackgroundArtisan {
            public array $calls = [];

            public function run(string $command, array $arguments = []): void
            {
                $this->calls[] = [$command, $arguments];
            }
        };
        app()->instance(BackgroundArtisan::class, $background);

        $user = User::query()->create(['phone' => '13800990501', 'nick_name' => 'Extractor User']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);

        $response = $this->actingAs($user, 'web')->postJson('/user/video-copy-extractor', [
            'share_text' => '3.21 复制打开抖音 https://v.douyin.com/test-link/ 看视频',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.material.source_platform', 'douyin')
            ->assertJsonPath('data.material.title', '孩子不敢开口怎么办')
            ->assertJsonPath('data.material.transcription_status', 'pending')
            ->assertJsonPath('data.reused', false);

        $materialId = (int) $response->json('data.material.id');
        $this->assertDatabaseHas('content_materials', [
            'id' => $materialId,
            'user_id' => $user->id,
            'source_method' => 'link',
            'media_url' => 'https://cdn.test/video.mp4',
        ]);
        $this->assertCount(2, $background->calls);
        $this->assertSame('content-materials:prepare-media', $background->calls[0][0]);
        $this->assertNotContains('--transcribe', $background->calls[0][1]);
        $this->assertSame('content-materials:prepare-media', $background->calls[1][0]);
        $this->assertContains('--transcribe', $background->calls[1][1]);
        $this->assertDatabaseHas('user_transactions', [
            'user_id' => $user->id,
            'transaction_type' => UserTransaction::TransactionType_ContentMaterial,
            'price' => '0.0200',
        ]);
    }

    public function test_it_reuses_an_existing_link_without_duplicate_collection_fee(): void
    {
        config()->set('services.tikhub.api_key', 'test-key');
        config()->set('services.tikhub.base_url', 'https://example.test');
        Http::fake([
            'example.test/api/v1/hybrid/video_data*' => Http::response([
                'code' => 200,
                'data' => ['data' => ['aweme_detail' => $this->douyinPayload()]],
            ]),
        ]);
        $background = new class extends BackgroundArtisan {
            public int $callCount = 0;

            public function run(string $command, array $arguments = []): void
            {
                $this->callCount++;
            }
        };
        app()->instance(BackgroundArtisan::class, $background);

        $user = User::query()->create(['phone' => '13800990502', 'nick_name' => 'Extractor User']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
        $payload = ['share_text' => 'https://v.douyin.com/test-link/'];

        $this->actingAs($user, 'web')->postJson('/user/video-copy-extractor', $payload)->assertOk();
        $second = $this->actingAs($user, 'web')->postJson('/user/video-copy-extractor', $payload)->assertOk();

        $second->assertJsonPath('data.reused', true);
        $this->assertSame(2, $background->callCount);
        $this->assertSame(1, ContentMaterial::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, UserTransaction::query()
            ->where('user_id', $user->id)
            ->where('price', '0.0200')
            ->count());
    }

    public function test_it_reuses_a_benchmark_material_with_the_same_platform_work_id(): void
    {
        config()->set('services.tikhub.api_key', 'test-key');
        config()->set('services.tikhub.base_url', 'https://example.test');
        Http::fake([
            'example.test/api/v1/hybrid/video_data*' => Http::response([
                'code' => 200,
                'data' => $this->douyinPayload(),
            ]),
        ]);

        $user = User::query()->create(['phone' => '13800990506', 'nick_name' => 'Dedupe User']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
        $existing = ContentMaterial::query()->create([
            'user_id' => $user->id,
            'source_platform' => 'douyin',
            'source_method' => 'benchmark_account',
            'external_id' => 'douyin-video-1',
            'source_url' => 'https://www.douyin.com/video/douyin-video-1',
            'content_type' => 'video',
            'status' => 'library',
            'title' => 'Existing benchmark material',
            'transcription_status' => 'completed',
            'transcript' => 'Existing transcript',
        ]);

        $response = $this->actingAs($user, 'web')->postJson('/user/video-copy-extractor', [
            'share_text' => 'https://v.douyin.com/a-new-share-link/',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.reused', true)
            ->assertJsonPath('data.material.id', $existing->id);

        $this->assertSame(1, ContentMaterial::query()->where('user_id', $user->id)->count());
        $this->assertNotNull($existing->fresh()->link_extracted_at);
        $this->assertSame(0, UserTransaction::query()
            ->where('user_id', $user->id)
            ->where('price', '0.0200')
            ->count());

        $this->actingAs($user, 'web')->getJson('/user/video-copy-extractor')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $existing->id);
    }

    public function test_it_downloads_a_cached_video_through_the_site(): void
    {
        $user = User::query()->create(['phone' => '13800990505', 'nick_name' => 'Download User']);
        $material = ContentMaterial::query()->create([
            'user_id' => $user->id,
            'source_platform' => 'douyin',
            'source_method' => 'link',
            'source_url' => 'https://v.douyin.com/download-test/',
            'content_type' => 'video',
            'status' => 'inbox',
            'title' => 'Download material',
        ]);

        $directory = storage_path('app/content-material-preview');
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        $path = $directory.'/'.$material->id.'.mp4';
        $this->createTestVideo($path);

        try {
            $response = $this->actingAs($user, 'web')
                ->get('/user/content-materials/'.$material->id.'/download');

            $response->assertOk();
            $this->assertStringContainsString(
                'attachment; filename=material-'.$material->id.'.mp4',
                (string) $response->headers->get('content-disposition')
            );
        } finally {
            @unlink($path);
        }
    }

    public function test_it_downloads_audio_extracted_from_the_cached_video(): void
    {
        $user = User::query()->create(['phone' => '13800990507', 'nick_name' => 'Audio Download User']);
        $material = ContentMaterial::query()->create([
            'user_id' => $user->id,
            'source_platform' => 'douyin',
            'source_method' => 'link',
            'source_url' => 'https://v.douyin.com/audio-download-test/',
            'content_type' => 'video',
            'status' => 'inbox',
            'title' => 'Audio download material',
        ]);

        $directory = storage_path('app/content-material-preview');
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        $videoPath = $directory.'/'.$material->id.'.mp4';
        $audioPath = $directory.'/'.$material->id.'.mp3';
        $this->createTestVideo($videoPath);

        try {
            $response = $this->actingAs($user, 'web')
                ->get('/user/content-materials/'.$material->id.'/download/audio');

            $response->assertOk();
            $this->assertStringContainsString(
                'attachment; filename=material-'.$material->id.'-audio.mp3',
                (string) $response->headers->get('content-disposition')
            );
            $this->assertFileExists($audioPath);
            $this->assertGreaterThan(256, filesize($audioPath));
        } finally {
            @unlink($videoPath);
            @unlink($audioPath);
        }
    }

    public function test_it_lists_only_the_current_users_link_extraction_history(): void
    {
        $user = User::query()->create(['phone' => '13800990503', 'nick_name' => 'History User']);
        $other = User::query()->create(['phone' => '13800990504', 'nick_name' => 'Other User']);

        ContentMaterial::query()->create([
            'user_id' => $user->id,
            'source_platform' => 'douyin',
            'source_method' => 'link',
            'source_url' => 'https://v.douyin.com/history-one/',
            'content_type' => 'video',
            'status' => 'library',
            'title' => '已审核素材',
            'transcription_status' => 'completed',
            'transcript' => '已经完成的口播。',
        ]);
        ContentMaterial::query()->create([
            'user_id' => $other->id,
            'source_platform' => 'douyin',
            'source_method' => 'link',
            'source_url' => 'https://v.douyin.com/other-user/',
            'content_type' => 'video',
            'status' => 'inbox',
            'title' => '其他用户素材',
        ]);

        $response = $this->actingAs($user, 'web')->getJson('/user/video-copy-extractor');

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', '已审核素材')
            ->assertJsonPath('data.items.0.status', 'library');
    }

    private function douyinPayload(): array
    {
        return [
            'aweme_id' => 'douyin-video-1',
            'desc' => '孩子不敢开口怎么办',
            'author' => ['nickname' => '鲸贝英语'],
            'video' => [
                'duration' => 15000,
                'cover' => ['url_list' => ['https://cdn.test/cover.jpg']],
                'play_addr' => [
                    'data_size' => 102400,
                    'width' => 720,
                    'url_list' => ['https://cdn.test/video.mp4'],
                ],
            ],
            'music' => ['play_url' => ['url_list' => ['https://cdn.test/audio.mp3']]],
        ];
    }

    private function createTestVideo(string $path): void
    {
        $process = new Process([
            'ffmpeg', '-y', '-f', 'lavfi', '-i', 'color=c=black:s=64x64:d=0.5',
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=0.5',
            '-shortest', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', $path,
        ]);
        $process->setTimeout(30)->run();

        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
    }
}
