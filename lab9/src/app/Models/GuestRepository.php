<?php
declare(strict_types=1);

namespace App\Models;

final class GuestRepository extends PgRepository
{
    protected string $table = 'guests';
    protected string $columns = 'id, name';
}
