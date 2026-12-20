<?php
declare(strict_types=1);

namespace App\Models;

// Чтение справочника гостей не кешируется. Изменения влияют на брони.
final class CachedGuestRepository extends GuestRepository
{
    use InvalidatesBookings;
}
