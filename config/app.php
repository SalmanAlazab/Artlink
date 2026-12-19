<?php

declare(strict_types=1);

return [
    'name'              => env('APP_NAME', 'Artlink'),
    'env'               => env('APP_ENV', 'production'),
    'debug'             => (bool) env('APP_DEBUG', false),
    'url'               => env('APP_URL', 'http://localhost:8080'),
    'timezone'          => 'UTC',
    'locale'            => env('APP_LOCALE', 'ar'),
    'fallback_locale'   => env('APP_FALLBACK_LOCALE', 'en'),
    'supported_locales' => ['ar', 'en'],
    'cipher'            => 'AES-256-CBC',
    'key'               => env('APP_KEY'),
];
