<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Cache;

final class ReportRepository
{
    public function summary(): array
    {
        return Cache::remember('report:summary:v' . CacheRevision::current(), 120,
            fn() => Database::connection()->query("
                SELECT r.id, r.title, COUNT(b.id) AS total,
                       COUNT(*) FILTER (WHERE b.status = 'done') AS completed,
                       COALESCE(SUM(b.check_out - b.check_in), 0) AS nights
                FROM rooms r LEFT JOIN bookings b ON r.id = b.room_id
                GROUP BY r.id, r.title ORDER BY r.id
            ")->fetchAll());
    }
}
