<?php

return [
    'secret' => env('JWT_SECRET'),
    'algo' => 'HS256',
    'ttl' => (int) env('JWT_TTL', 1440),
    'refresh_ttl' => 0,
    'required_claims' => ['iss', 'iat', 'exp', 'nbf', 'sub', 'jti', 'phien'],
    'blacklist_enabled' => true,
    'blacklist_grace_period' => 0,

    // Persistent, isolated storage for blacklists and account session versions.
    'cache_store' => env('JWT_CACHE_STORE', 'jwt'),
];
