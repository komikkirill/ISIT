<?php
return [
    'name' => 'HotelManage',
    'debug' => getenv('APP_DEBUG') === '1',
    'token_ttl' => 7200,
    'cors_origins' => [],
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('DB_PORT') ?: 5434),
        'name' => getenv('DB_NAME') ?: 'hotel10',
        'user' => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: 'secret',
    ],
    'cache' => [
        'enabled' => getenv('CACHE_ENABLED') !== '0',
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('REDIS_PORT') ?: 6380),
        'prefix' => 'lab10:hotel:',
        'timeout' => 0.5,
    ],
];
