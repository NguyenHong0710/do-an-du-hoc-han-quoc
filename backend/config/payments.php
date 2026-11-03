<?php

return [
    'acceptance_enabled' => (bool) env('HP_SEPAY_ACCEPTANCE_ENABLED', false),
    // Opt-in only. Existing installations remain unable to collect money.
    'mode' => env('HP_PAYMENTS_MODE', 'disabled'), // disabled, simulation, sandbox, live
    'live_approved' => (bool) env('HP_PAYMENTS_LIVE_APPROVED', false),
    'webhook_auth' => env('SEPAY_WEBHOOK_AUTH', 'hmac'), // hmac; api_key is test-only, no fallback
    'webhook_secret' => env('SEPAY_WEBHOOK_SECRET', ''),
    'webhook_api_key' => env('SEPAY_WEBHOOK_API_KEY', ''),
    'account_number' => env('SEPAY_MB_ACCOUNT_NUMBER', ''),
    'account_name' => env('SEPAY_MB_ACCOUNT_NAME', ''),
    'gateway' => 'MBBank',
    'bank_bin' => '970422',
];
