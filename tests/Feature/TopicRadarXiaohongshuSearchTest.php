<?php

namespace Tests\Feature;

use App\Models\TopicRadarKeyword;
use App\Models\TopicRadarRule;
use App\Services\TopicRadar\TikHubTopicRadarDiscoveryProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TopicRadarXiaohongshuSearchTest extends TestCase
{
    public function test_nested_notes_are_normalized_into_discoveries(): void
    {
        config()->set('services.tikhub.api_key', 'test-key');
        config()->set('services.tikhub.base_url', 'https://tikhub.test');
        Http::fake(['tikhub.test/*' => Http::response(['code' => 200, 'data' => ['data' => ['items' => [
            ['model_type' => 'note', 'note' => ['id' => 'note123', 'title' => '升学经验', 'timestamp' => 1782377528,
                'xsec_token' => 'safe-token', 'user' => ['userid' => 'user123', 'nickname' => '作者'],
                'comments_count' => 12, 'shared_count' => 3, 'images_list' => [['url' => 'https://example.test/cover.jpg']]]],
        ]]]], 200)]);
        $rule = new TopicRadarRule(['lookback_days' => 30]);
        $keyword = new TopicRadarKeyword(['keyword' => '升学']);
        $items = app(TikHubTopicRadarDiscoveryProvider::class)->search($rule, $keyword, 'xiaohongshu')['discoveries'];
        $this->assertCount(1, $items);
        $this->assertSame('note123', $items[0]['external_id']);
        $this->assertSame('升学经验', $items[0]['title']);
        $this->assertSame('user123', $items[0]['author_external_id']);
        $this->assertSame(12, $items[0]['metrics']['comments']);
        $this->assertSame(3, $items[0]['metrics']['shares']);
        $this->assertStringContainsString('/explore/note123?xsec_token=safe-token', $items[0]['url']);
    }
}
