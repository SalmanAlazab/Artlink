<?php

declare(strict_types=1);

return [
    'pagination' => [
        'default_per_page' => max(1, (int) env('ARTLINK_DEFAULT_PER_PAGE', 12)),
        'max_per_page'     => max(1, min(60, (int) env('ARTLINK_MAX_PER_PAGE', 24))),
        'max_page'         => 500,
    ],

    'cache_ttl' => [
        'categories'       => max(30, (int) env('ARTLINK_CACHE_TTL_CATEGORIES', 600)),
        'feed'             => max(15, (int) env('ARTLINK_CACHE_TTL_FEED', 120)),
        'detail'           => max(30, (int) env('ARTLINK_CACHE_TTL_DETAIL', 300)),
        'jitter_percent'   => max(0, min(30, (int) env('ARTLINK_CACHE_JITTER_PERCENT', 15))),
        'lock_seconds'     => max(2, min(30, (int) env('ARTLINK_CACHE_LOCK_SECONDS', 10))),
        'lock_wait_seconds'=> max(1, min(10, (int) env('ARTLINK_CACHE_LOCK_WAIT_SECONDS', 3))),
    ],

    'query' => [
        'lock_timeout_ms' => max(500, min(15000, (int) env('DB_LOCK_TIMEOUT_MS', 3000))),
    ],

    'external' => [
        'contact_webhook_url'     => (string) env('ARTLINK_CONTACT_WEBHOOK_URL', ''),
        'timeout_seconds'         => max(0.5, min(10.0, (float) env('ARTLINK_CONTACT_WEBHOOK_TIMEOUT', 2.5))),
        'connect_timeout_seconds' => max(0.5, min(5.0, (float) env('ARTLINK_CONTACT_WEBHOOK_CONNECT_TIMEOUT', 1.5))),
        'max_retries'             => max(0, min(3, (int) env('ARTLINK_CONTACT_WEBHOOK_RETRIES', 2))),
        'retry_backoff_ms'        => max(50, min(2000, (int) env('ARTLINK_CONTACT_WEBHOOK_BACKOFF_MS', 250))),
        'cb_failure_threshold'    => max(2, min(20, (int) env('ARTLINK_CB_FAILURE_THRESHOLD', 5))),
        'cb_cooldown_seconds'     => max(10, min(300, (int) env('ARTLINK_CB_COOLDOWN_SECONDS', 60))),
    ],

    'brand' => [
        'name_en'          => 'Artlink',
        'name_ar'          => 'آرتلينك',
        'logo_path'        => '/assets/logo-artlink.svg',
        'instagram_handle' => 'artlink1',
        'instagram_url'    => 'https://instagram.com/artlink1',
        'colors'           => [
            'navy'  => '#0E294B',
            'coral' => '#F26430',
        ],
    ],

    'security' => [
        'admin_token'              => (string) env('ARTLINK_ADMIN_TOKEN', ''),
        'editor_token'             => (string) env('ARTLINK_EDITOR_TOKEN', ''),
        'analyst_token'            => (string) env('ARTLINK_ANALYST_TOKEN', ''),
        'csrf_secret'              => (string) env('ARTLINK_CSRF_SECRET', env('ARTLINK_ADMIN_TOKEN', '')),
        'upload_token'             => (string) env('ARTLINK_UPLOAD_TOKEN', ''),
        'ip_hash_salt'             => (string) env('ARTLINK_IP_HASH_SALT', 'artlink-default-salt'),
        'max_json_bytes'           => max(4096, (int) env('ARTLINK_MAX_JSON_BYTES', 65536)),
        'max_upload_request_bytes' => max(1048576, (int) env('ARTLINK_MAX_UPLOAD_REQUEST_BYTES', 6 * 1024 * 1024)),
        'rate_limit_search'        => max(5, (int) env('ARTLINK_RATE_LIMIT_SEARCH', 60)),
        'rate_limit_clicks'        => max(5, (int) env('ARTLINK_RATE_LIMIT_CLICKS', 40)),
        'rate_limit_admin'         => max(5, (int) env('ARTLINK_RATE_LIMIT_ADMIN', 30)),
    ],

    'uploads' => [
        'disk'              => (string) env('MEDIA_DISK', 'artlink_local'),
        'cdn_url'           => rtrim((string) env('MEDIA_CDN_URL', ''), '/'),
        'cache_control'     => (string) env('MEDIA_CACHE_CONTROL', 'public, max-age=31536000, immutable'),
        'max_bytes'         => 5 * 1024 * 1024, // 5 MB
        'max_width'         => 4096,
        'max_height'        => 4096,
        'display_width'     => 1600,
        'thumb_width'       => 640,
        'responsive_widths' => [320, 640, 1200],
        'default_sizes'     => '(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw',
        'jpeg_quality'      => 82,
        'webp_quality'      => 80,
        'allowed_mimes' => [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ],
    ],
];
