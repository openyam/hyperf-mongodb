<?php

declare(strict_types=1);

use Hyperf\GoTask\ConfigProvider;

use function Hyperf\Support\env;

$host = (string) env('MONGODB_HOST', '127.0.0.1');
$port = (int) env('MONGODB_PORT', 27017);
$username = (string) env('MONGODB_USERNAME', '');
$password = (string) env('MONGODB_PASSWORD', '');
$authDatabase = (string) env('MONGODB_AUTH_DATABASE', 'admin');
$credentials = $username === '' ? '' : sprintf('%s:%s@', rawurlencode($username), rawurlencode($password));
$authSource = $username === '' ? '' : sprintf('/?authSource=%s', rawurlencode($authDatabase));
$fallbackUri = sprintf('mongodb://%s%s:%d%s', $credentials, $host, $port, $authSource);

return [
    'default' => env('MONGODB_CONNECTION', 'default'),
    'connections' => [
        'default' => [
            'driver' => env('MONGODB_DRIVER', 'gotask'),
            'uri' => env('MONGODB_URI', $fallbackUri),
            'database' => env('MONGODB_DATABASE', 'hyperf'),
            'connect_timeout' => env('MONGODB_CONNECT_TIMEOUT', '3s'),
            'read_write_timeout' => env('MONGODB_READ_WRITE_TIMEOUT', '60s'),
            'options' => [],
        ],
    ],
    'sidecar' => ['address' => ConfigProvider::address()],
    'type_map' => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
    'cursor_batch_size' => 1000,
    'slow_query_threshold_ms' => (float) env('MONGODB_SLOW_QUERY_THRESHOLD_MS', 0),
];
