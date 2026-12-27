<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

// Брони содержат ФИО гостя и название номера через JOIN.
trait InvalidatesBookings
{
    private function invalidate(): void
    {
        if ($this->table === 'rooms') {
            Cache::forget('rooms:all:v' . Cache::version('rooms:version'));
            CacheRevision::current('rooms');
        }
        CacheRevision::changed();
    }

    public function add(array $data): array
    {
        $row = parent::add($data);
        $this->invalidate();
        return $row;
    }

    public function update(int $id, array $data): ?array
    {
        $row = parent::update($id, $data);
        if ($row !== null) {
            $this->invalidate();
        }
        return $row;
    }

    public function delete(int $id): bool
    {
        $deleted = parent::delete($id);
        if ($deleted) {
            $this->invalidate();
        }
        return $deleted;
    }
}
