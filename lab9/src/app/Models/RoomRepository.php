<?php
declare(strict_types=1);

namespace App\Models;

final class RoomRepository extends PgRepository
{
    protected string $table = 'rooms';
    protected string $columns = 'id, title, description, nightly_rate';
}
