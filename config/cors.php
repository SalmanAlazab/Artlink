<?php

declare(strict_types=1);

return [
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', env('APP_URL', 'http://localhost:8080'))),
    ))),

    'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'],

    'allowed_headers' => [
        'Content-Type',
        'Authorization',
        'X-Admin-Token',
        'X-CSRF-Token',
        'X-Request-ID',
        'If-None-Match',
    ],

    'exposed_headers' => [
        'ETag',
        'X-Request-ID',
        'X-API-Version',
        'X-RateLimit-Limit',
        'X-RateLimit-Remaining',
        'Server-Timing',
    ],

    'max_age' => 600,
];
