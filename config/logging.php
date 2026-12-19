<?php

declare(strict_types=1);

use App\Logging\ConfigureStructuredLogger;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;

return [
    'default' => env('LOG_CHANNEL', 'json_file'),

    'channels' => [
        'json_file' => [
            'driver'               => 'monolog',
            'level'                => env('LOG_LEVEL', 'info'),
            'handler'              => StreamHandler::class,
            'formatter'            => JsonFormatter::class,
            'tap'                  => [ConfigureStructuredLogger::class],
            'with'                 => [
                'stream' => storage_path('logs/artlink.jsonl'),
            ],
            'replace_placeholders' => true,
        ],

        'json_stderr' => [
            'driver'               => 'monolog',
            'level'                => env('LOG_LEVEL', 'info'),
            'handler'              => StreamHandler::class,
            'formatter'            => JsonFormatter::class,
            'tap'                  => [ConfigureStructuredLogger::class],
            'with'                 => [
                'stream' => 'php://stderr',
            ],
            'replace_placeholders' => true,
        ],
    ],
];
