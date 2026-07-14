<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Voice Clone Provider
    |--------------------------------------------------------------------------
    |
    | The UI intentionally uses generic product wording. These settings can
    | point to Fish Audio, a compatible relay, or a self-hosted service that
    | implements the same create-model and text-to-speech endpoints.
    |
    */

    'api_key' => env('VOICE_CLONE_API_KEY', env('FISH_AUDIO_API_KEY', '')),
    'base_url' => rtrim(env('VOICE_CLONE_API_BASE_URL', 'https://api.fish.audio'), '/'),
    'create_model_path' => env('VOICE_CLONE_CREATE_MODEL_PATH', '/model'),
    'tts_path' => env('VOICE_CLONE_TTS_PATH', '/v1/tts'),
    'asr_path' => env('VOICE_CLONE_ASR_PATH', '/v1/asr'),
    'tts_model' => env('VOICE_CLONE_TTS_MODEL', 's2-pro'),
    'connect_timeout' => (int) env('VOICE_CLONE_CONNECT_TIMEOUT', 60),
    'timeout' => (int) env('VOICE_CLONE_TIMEOUT', 300),
    'max_upload_kb' => (int) env('VOICE_CLONE_MAX_UPLOAD_KB', 51200),
    'proxy' => env('VOICE_CLONE_PROXY', ''),
    'create_voice_fee' => (float) env('VOICE_CLONE_CREATE_VOICE_FEE', 5),
    'tts_usd_per_million_bytes' => (float) env('FISH_AUDIO_TTS_USD_PER_MILLION_BYTES', 15),
    'usd_cny_rate' => (float) env('FISH_AUDIO_USD_CNY_RATE', 7.2),
    'tts_billing_multiplier' => (float) env('VOICE_CLONE_TTS_BILLING_MULTIPLIER', 5),
];
