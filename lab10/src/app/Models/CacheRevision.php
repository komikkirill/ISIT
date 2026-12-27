<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;
use App\Core\Database;

final class CacheRevision
{
    public static function current(string $group = 'bookings'): int
    {
        if (!Cache::redis()) {
            return 0;
        }
        $row = Database::connection()->query('SELECT bookings, rooms FROM cache_versions WHERE id = 1')->fetch();
        return Cache::sync($group . ':version', (int)$row[$group]);
    }

    public static function changed(?int $id = null): void
    {
        // Удаление экономит память. Даже при пропуске DEL старый ключ уже недоступен.
        $old = Cache::version('bookings:version');
        $keys = ["report:summary:v$old"];
        if ($id !== null) {
            $keys[] = "bookings:item:$id:v$old";
        }
        Cache::forget(...$keys);
        self::current();
    }
}
