<?php

declare(strict_types=1);

return [
    'mock_mode' => filter_var(env('INTERVIEW_MOCK_MODE', true), FILTER_VALIDATE_BOOLEAN),

    'stt' => [
        'provider' => env('STT_PROVIDER', 'browser'), // browser | deepgram
    ],

    'deepgram' => [
        'api_key' => env('DEEPGRAM_API_KEY', ''),
        'project_id' => env('DEEPGRAM_PROJECT_ID', ''),
        'tts_model' => env('DEEPGRAM_TTS_MODEL', 'aura-2-thalia-en'),
    ],

    'llm' => [
        'provider' => env('LLM_PROVIDER', 'openrouter'),
        'openrouter_api_key' => env('OPENROUTER_API_KEY', ''),
        'openrouter_fast_model' => env('OPENROUTER_FAST_MODEL', 'google/gemini-2.0-flash-001'),
        'openrouter_eval_model' => env('OPENROUTER_EVAL_MODEL', 'google/gemini-2.5-flash'),
        'openrouter_json_format' => filter_var(env('OPENROUTER_JSON_FORMAT', false), FILTER_VALIDATE_BOOLEAN),
        'gemini_api_key' => env('GEMINI_API_KEY', ''),
        'gemini_fast_model' => env('GEMINI_FAST_MODEL', 'gemini-2.0-flash'),
        'gemini_eval_model' => env('GEMINI_EVAL_MODEL', 'gemini-2.5-flash'),
    ],

    'tts' => [
        'provider' => env('TTS_PROVIDER', 'browser'), // browser | cartesia | deepgram
        'cartesia_api_key' => env('CARTESIA_API_KEY', ''),
        'cartesia_voice_id' => env('CARTESIA_VOICE_ID', 'a0e99841-438c-4a64-b679-ae501e7d6091'),
    ],

    'avatar' => [
        'enabled' => filter_var(env('INTERVIEW_AVATAR_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        // Optional override for the bundled GLB avatar (must be TalkingHead/ARKit compatible).
        'model_url' => env('INTERVIEW_AVATAR_MODEL_URL'),
    ],
];
