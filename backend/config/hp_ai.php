<?php
return [
    'enabled' => env('HP_AI_ENABLED', true),
    'key' => env('GEMINI_API_KEY', ''),
    'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    'timeout' => (int) env('HP_AI_TIMEOUT', 25),
    'per_minute' => (int) env('HP_AI_PER_MINUTE', 6),
    'daily_calls' => (int) env('HP_AI_DAILY_CALLS', 100),
    'cache_store' => 'file',
];
