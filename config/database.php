<?php

declare(strict_types=1);

$sqlsrvOptions = [
    PDO::ATTR_ERRMODE           => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES  => false,
    PDO::ATTR_STRINGIFY_FETCHES => false,
];

if (defined('PDO::SQLSRV_ATTR_ENCODING') && defined('PDO::SQLSRV_ENCODING_UTF8')) {
    $sqlsrvOptions[PDO::SQLSRV_ATTR_ENCODING] = PDO::SQLSRV_ENCODING_UTF8;
}
if (defined('PDO::SQLSRV_ATTR_QUERY_TIMEOUT')) {
    $sqlsrvOptions[PDO::SQLSRV_ATTR_QUERY_TIMEOUT] = max(1, (int) env('DB_QUERY_TIMEOUT', 5));
}

$writeHost = (string) env('DB_HOST', '127.0.0.1');
$writePort = (string) env('DB_PORT', '1433');
$readHost = (string) env('DB_READ_HOST', $writeHost);
$readPort = (string) env('DB_READ_PORT', $writePort);

return [
    'default'       => env('DB_CONNECTION', 'sqlsrv'),
    'slow_query_ms' => max(0, (int) env('DB_SLOW_QUERY_MS', 150)),

    'transient_retry' => [
        'max_attempts'    => max(1, min(5, (int) env('DB_TRANSIENT_RETRIES', 3))),
        'backoff_ms'      => max(0, min(1000, (int) env('DB_TRANSIENT_BACKOFF_MS', 150))),
        'retryable_codes' => ['08S01', '08001', '40001', '40197', '40501', '40613', '49918', 'HYT00', '1205', '10054'],
    ],

    'connections' => [
        'sqlsrv' => [
            'driver'                   => 'sqlsrv',
            'url'                      => env('DB_URL'),
            'read'                     => [
                'host' => array_values(array_filter(array_map('trim', explode(',', $readHost)))),
                'port' => $readPort,
            ],
            'write'                    => [
                'host' => [$writeHost],
                'port' => $writePort,
            ],
            'sticky'                   => true,
            'database'                 => env('DB_DATABASE', 'ArtlinkDB'),
            'username'                 => env('DB_USERNAME', 'sa'),
            'password'                 => env('DB_PASSWORD', ''),
            'charset'                  => 'utf8',
            'prefix'                   => '',
            'prefix_indexes'           => true,
            'encrypt'                  => env('DB_ENCRYPT', 'yes'),
            'trust_server_certificate' => filter_var(env('DB_TRUST_SERVER_CERTIFICATE', true), FILTER_VALIDATE_BOOL),
            'pooling'                  => filter_var(env('DB_CONNECTION_POOLING', true), FILTER_VALIDATE_BOOL),
            'max_pool_size'            => max(10, min(500, (int) env('DB_MAX_POOL_SIZE', 100))),
            'login_timeout'            => max(1, min(30, (int) env('DB_LOGIN_TIMEOUT', 5))),
            'options'                  => $sqlsrvOptions,
        ],

        // Used exclusively for fast isolated PHPUnit tests
        'sqlite' => [
            'driver'                  => 'sqlite',
            'database'                => env('DB_DATABASE', ':memory:'),
            'prefix'                  => '',
            'foreign_key_constraints' => true,
        ],
    ],

    'migrations' => [
        'table'                  => 'migrations',
        'update_date_on_publish' => true,
    ],

    'redis' => [
        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => 'redis',
            'prefix'  => env('CACHE_PREFIX', 'artlink_v1_'),
        ],

        'default' => [
            'host'         => env('REDIS_HOST', '127.0.0.1'),
            'password'     => env('REDIS_PASSWORD'),
            'port'         => env('REDIS_PORT', '6379'),
            'database'     => env('REDIS_DB', '0'),
            'timeout'      => (float) env('REDIS_TIMEOUT', 1.0),
            'read_timeout' => (float) env('REDIS_READ_TIMEOUT', 1.0),
        ],

        'cache' => [
            'host'         => env('REDIS_HOST', '127.0.0.1'),
            'password'     => env('REDIS_PASSWORD'),
            'port'         => env('REDIS_PORT', '6379'),
            'database'     => env('REDIS_CACHE_DB', '1'),
            'timeout'      => (float) env('REDIS_TIMEOUT', 1.0),
            'read_timeout' => (float) env('REDIS_READ_TIMEOUT', 1.0),
        ],
    ],
];
