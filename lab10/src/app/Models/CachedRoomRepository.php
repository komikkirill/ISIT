<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

final class CachedRoomRepository extends RoomRepository
{
    use InvalidatesBookings;

    public function all(): array
    {
        $key = 'rooms:all:v' . CacheRevision::current('rooms');
        return Cache::remember($key, 300, fn() => parent::all());
    }
}
