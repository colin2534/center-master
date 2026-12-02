<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

// Explicit fixtures replace the retired request-time provider auto-seeding.
function configureAiCategoryForTest(string $category): void
{
    $prefix = $category === 'audio' ? 'voice_clone' : ($category === 'video_local' ? 'services.h3_comfy' : 'ai_gateway');
    $base = config($prefix.($category === 'chat' ? '.yunwu_base_url' : '.base_url'));
    $key = config($prefix.($category === 'chat' ? '.yunwu_api_key' : ($category === 'video_local' ? '.token' : '.api_key')));
    $pipeline = $category === 'video_local' && filled(config('services.h3_pipeline.base_url'));
    \App\Models\AiApiIntegration::updateOrCreate(['category' => $category, 'is_default' => true], [
        'name' => 'Explicit test provider', 'provider' => $category === 'audio' ? 'fish_audio' : ($category === 'video_local' ? 'h3_comfy' : 'openai_compatible'),
        'base_url' => $pipeline ? config('services.h3_pipeline.base_url') : ($base ?: 'https://test.example/v1'),
        'api_key' => $pipeline ? config('services.h3_pipeline.token', '') : ($key ?: 'test-key'),
        'model' => $category === 'audio' ? 's2-pro' : ($category === 'video_local' ? 'minimax-h3-comfy' : config('ai_gateway.default_chat_model', 'test-model')),
        'endpoint_path' => $pipeline ? '/v1/video/reference-generations' : ($category === 'video_local' ? '/prompt' : '/chat/completions'),
        'enabled' => true,
    ]);
}
