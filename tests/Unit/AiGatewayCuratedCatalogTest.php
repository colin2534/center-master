<?php

use App\Models\AiApiIntegration;
use App\Services\AiGateway\AiCategoryCatalog;

it('exposes only enabled category defaults and never provider secrets', function () {
    $base = ['category' => 'chat', 'name' => 'APIFAN', 'provider' => 'apifan', 'base_url' => 'https://example.com/v1',
        'api_key' => 'private-key', 'model' => 'gpt-6.1-sol', 'enabled' => true, 'is_default' => true];
    AiApiIntegration::create($base);
    AiApiIntegration::create(array_merge($base, ['name' => 'Reserve', 'model' => 'deepseek-chat', 'is_default' => false, 'enabled' => false]));
    $catalog = AiCategoryCatalog::models();
    expect(array_column($catalog, 'model'))->toBe(['gpt-6.1-sol']);
    expect($catalog[0])->not->toHaveKeys(['api_key', 'base_url']);
});
