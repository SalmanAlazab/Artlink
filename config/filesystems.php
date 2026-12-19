<?php

declare(strict_types=1);

return [
    'default' => env('MEDIA_DISK', 'artlink_local'),

    'disks' => [
        'artlink_local' => [
            'driver'     => 'local',
            'root'       => public_path('uploads'),
            'url'        => rtrim((string) env('MEDIA_CDN_URL', env('APP_URL', 'http://localhost:8080')), '/') . '/uploads',
            'visibility' => 'public',
            'throw'      => false,
        ],

        // Optional external S3 / R2 / Azure-compatible object storage backed by CDN
        's3_media' => [
            'driver'                  => 's3',
            'key'                     => env('MEDIA_S3_KEY'),
            'secret'                  => env('MEDIA_S3_SECRET'),
            'region'                  => env('MEDIA_S3_REGION', 'me-central-1'),
            'bucket'                  => env('MEDIA_S3_BUCKET'),
            'url'                     => env('MEDIA_CDN_URL'),
            'endpoint'                => env('MEDIA_S3_ENDPOINT'),
            'use_path_style_endpoint' => filter_var(env('MEDIA_S3_USE_PATH_STYLE', false), FILTER_VALIDATE_BOOL),
            'visibility'              => 'public',
            'options'                 => [
                'CacheControl' => env('MEDIA_CACHE_CONTROL', 'public, max-age=31536000, immutable'),
            ],
            'throw'                   => false,
        ],
    ],
];
