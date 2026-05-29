<?php

return [
    'yunwu_base_url' => rtrim(env('YUNWU_BASE_URL', env('YUNWU_API_BASE_URL', 'https://yunwu.ai/v1')), '/'),
    'yunwu_api_key' => env('YUNWU_API_KEY'),

    'default_chat_model' => env('DEFAULT_CHAT_MODEL', env('YUNWU_CHAT_MODEL', env('YUNWU_DEFAULT_MODEL', 'gpt-5.5'))),
    'default_image_model' => env('DEFAULT_IMAGE_MODEL', env('YUNWU_IMAGE_MODEL', 'gpt-image-2')),
    'default_vision_model' => env('DEFAULT_VISION_MODEL', ''),

    'rate_limit_per_minute' => (int) env('AI_GATEWAY_RATE_LIMIT_PER_MINUTE', 60),
    'default_balance' => (float) env('AI_GATEWAY_DEFAULT_BALANCE', 1000),
    'default_daily_limit' => (int) env('AI_GATEWAY_DEFAULT_DAILY_LIMIT', 500),
    'default_monthly_limit' => (int) env('AI_GATEWAY_DEFAULT_MONTHLY_LIMIT', 10000),
    'default_daily_image_limit' => (int) env('AI_GATEWAY_DEFAULT_DAILY_IMAGE_LIMIT', 20),
    'default_monthly_image_limit' => (int) env('AI_GATEWAY_DEFAULT_MONTHLY_IMAGE_LIMIT', 200),
    'default_chat_cost' => (float) env('AI_GATEWAY_DEFAULT_CHAT_COST', 0.01),
    'default_chat_input_token_price' => (float) env('AI_GATEWAY_DEFAULT_CHAT_INPUT_TOKEN_PRICE', 5),
    'default_chat_cached_input_token_price' => (float) env('AI_GATEWAY_DEFAULT_CHAT_CACHED_INPUT_TOKEN_PRICE', 0.5),
    'default_chat_output_token_price' => (float) env('AI_GATEWAY_DEFAULT_CHAT_OUTPUT_TOKEN_PRICE', 30),
    'default_chat_token_price_unit' => (int) env('AI_GATEWAY_DEFAULT_CHAT_TOKEN_PRICE_UNIT', 1000000),
    'default_image_cost' => (float) env('AI_GATEWAY_DEFAULT_IMAGE_COST', 20),
];
