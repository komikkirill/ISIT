<?php
declare(strict_types=1);

namespace App\Core;

use Redis;
use RedisException;

final class Cache
{
    private static ?Redis $redis = null;
    private static bool $failed = false;
    private static string $status = 'BYPASS';

    public static function enabled(): bool
    {
        return config('cache')['enabled'] && extension_loaded('redis')
            && !(config('debug') && ($_SERVER['HTTP_X_CACHE_MODE'] ?? '') === 'off');
    }

    public static function redis(): ?Redis
    {
        if (!self::enabled() || self::$failed) {
            return null;
        }
        if (self::$redis === null) {
            $c = config('cache');
            try {
                $redis = new Redis();
                $redis->connect($c['host'], $c['port'], $c['timeout'], null, 0, $c['timeout']);
                $redis->setOption(Redis::OPT_PREFIX, $c['prefix']);
                $redis->setOption(Redis::OPT_MAX_RETRIES, 0);
                if (!$redis->ping()) {
                    throw new RedisException('Нет ответа PING');
                }
                self::$redis = $redis;
            } catch (RedisException $e) {
                self::fail($e);
            }
        }
        return self::$redis;
    }

    private static function fail(RedisException $e): void
    {
        self::$failed = true;
        self::$redis = null;
        error_log('Redis: ' . $e->getMessage());
    }

    // Перехватываем только ошибки Redis. Исключения загрузчика обрабатывает PHP API.
    private static function execute(callable $operation): mixed
    {
        $redis = self::redis();
        if (!$redis) {
            return null;
        }
        try {
            return $operation($redis);
        } catch (RedisException $e) {
            self::fail($e);
            return null;
        }
    }

    public static function get(string $key): mixed
    {
        $raw = self::execute(fn(Redis $r) => $r->get($key));
        return is_string($raw) ? json_decode($raw, true) : null;
    }

    public static function set(string $key, mixed $value, int $ttl): void
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        self::execute(fn(Redis $r) => $r->setex($key, $ttl, $json));
    }

    public static function remember(string $key, int $ttl, callable $load): mixed
    {
        $cached = self::get($key);
        if ($cached !== null) {
            self::mark('HIT');
            return $cached;
        }
        $value = $load();
        if ($value !== null && self::redis()) {
            self::set($key, $value, $ttl);
        }
        self::mark(self::redis() ? 'MISS' : 'BYPASS');
        return $value;
    }

    public static function forget(string ...$keys): void
    {
        if ($keys) {
            self::execute(fn(Redis $r) => $r->del(...$keys));
        }
    }

    public static function version(string $name): int
    {
        return (int) self::get($name);
    }

    public static function bump(string $name): void
    {
        self::execute(fn(Redis $r) => $r->incr($name));
    }

    // Номер фиксируется в транзакции PostgreSQL. После сбоя Redis догоняет
    // его при первом чтении. Старый параллельный запрос не понижает версию.
    public static function sync(string $name, int $revision): int
    {
        $script = <<<'LUA'
local old = tonumber(redis.call('GET', KEYS[1])) or -1
local v = tonumber(ARGV[1])
if old + 1 == v then return redis.call('INCR', KEYS[1]) end
if old < v then redis.call('SET', KEYS[1], ARGV[1]) end
return v
LUA;
        self::execute(fn(Redis $r) => $r->eval($script, [$name, $revision], 1));
        return $revision;
    }

    public static function status(): string
    {
        return self::$status;
    }

    private static function mark(string $status): void
    {
        self::$status = $status;
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            header('X-Cache: ' . $status);
        }
    }

    public static function flushApp(): int
    {
        $prefix = config('cache')['prefix'];
        return (int) self::execute(static function (Redis $redis) use ($prefix) {
            $iterator = null;
            $removed = 0;
            do {
                $keys = $redis->scan($iterator, $prefix . '*', 200);
                foreach ($keys ?: [] as $key) {
                    if (str_starts_with($key, $prefix)) {
                        $removed += $redis->del(substr($key, strlen($prefix)));
                    }
                }
            } while ($iterator > 0);
            return $removed;
        });
    }
}
