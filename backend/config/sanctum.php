<?php

return [
    // Stage 3F uses personal access tokens only, without SPA session cookies.
    'stateful' => [],
    'guard' => [],
    'routes' => false,
    'expiration' => 1440,
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),
];
