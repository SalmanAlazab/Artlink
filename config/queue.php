<?php

declare(strict_types=1);

return [
    'default' => env('QUEUE_CONNECTION', 'redis'),

    'connections' => [
        'sync' => [
            'driver' => 'sync',
        ],

        'redis' => [
            'driver'       => 'redis',
            'connection'   => 'default',
            'queue'        => env('REDIS_QUEUE', 'default'),
            'retry_after'  => (int) env('QUEUE_RETRY_AFTER', 90),
            'block_for'    => 5,
            'after_commit' => true,
        ],

        // Dedicated connection tuning for CPU-intensive media compression jobs
        'redis_media' => [
            'driver'       => 'redis',
            'connection'   => 'default',
            'queue'        => 'media',
            'retry_after'  => (int) env('QUEUE_MEDIA_RETRY_AFTER', 180),
            'block_for'    => 5,
            'after_commit' => true,
        ],

        // Fast lightweight connection for high-volume contact click analytics
        'redis_analytics' => [
            'driver'       => 'redis',
            'connection'   => 'default',
            'queue'        => 'analytics',
            'retry_after'  => (int) env('QUEUE_ANALYTICS_RETRY_AFTER', 60),
            'block_for'    => 5,
            'after_commit' => true,
        ],
    ],

    'failed' => [
        'driver'   => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'sqlsrv'),
        'table'    => 'failed_jobs',
    ],
];
