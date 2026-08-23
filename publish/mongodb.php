<?php

declare(strict_types=1);

use Hyperf\GoTask\ConfigProvider;

use function Hyperf\Support\env;

return [
    'default' => env('MONGODB_CONNECTION', 'default'),
    'connections' => [
        'default' => [
            'driver' => env('MONGODB_DRIVER', 'gotask'),
            'uri' => env('MONGODB_URI', 'mongodb://127.0.0.1:27017'),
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
