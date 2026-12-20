<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

final class CachedBookingRepository extends BookingRepository
{
    public function find(int $id): ?array
    {
        // Проверка перед изменением всегда читает актуальную строку PostgreSQL.
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return parent::find($id);
        }
        $version = CacheRevision::current();
        return Cache::remember("bookings:item:$id:v$version", 60, fn() => parent::find($id));
    }

    public function search(string $status, string $q, string $sort, ?int $room = null, int $limit = 100, int $offset = 0): array
    {
        $params = [$status, $q, $sort, $room, $limit, $offset];
        $hash = md5(json_encode($params, JSON_THROW_ON_ERROR));
        $key = 'bookings:list:v' . CacheRevision::current() . ':' . $hash;
        return Cache::remember($key, 60, fn() => parent::search(...$params));
    }

    public function save(?int $id, array $fields): array
    {
        $row = parent::save($id, $fields);
        CacheRevision::changed($id);
        return $row;
    }

    public function delete(int $id): bool
    {
        $deleted = parent::delete($id);
        if ($deleted) {
            CacheRevision::changed($id);
        }
        return $deleted;
    }
}
