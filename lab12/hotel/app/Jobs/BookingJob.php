<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;

final class BookingJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO booking_events(job_id, booking_id, old_status, new_status)
             VALUES (:job, :booking_id, :old_status, :new_status) ON CONFLICT (job_id) DO NOTHING'
        );
        $stmt->execute(['job' => $jobId] + $payload);
    }
}
