<?php
return [
    'name' => 'HotelManage',
    'debug' => getenv('APP_DEBUG') === '1',
    'token_ttl' => 7200,
    'cors_origins' => [],
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('DB_PORT') ?: 5438),
        'name' => getenv('DB_NAME') ?: 'hotel12',
        'user' => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: 'secret',
    ],
    'queue' => [
        'mode' => 'async', 'prefix' => 'lab12:hotel:',
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('REDIS_PORT') ?: 6384),
        'timeout' => 0.5, 'read_timeout' => 10, 'max_attempts' => 3, 'backoff' => 2,
    ],
    'cache' => [
        'enabled' => getenv('CACHE_ENABLED') !== '0',
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('REDIS_PORT') ?: 6384),
        'prefix' => 'lab12:hotel:',
        'timeout' => 0.5,
    ],
];
