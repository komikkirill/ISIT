<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\CachedGuestRepository;

final class GuestController extends ResourceController
{
    public function __construct()
    {
        $this->repo = new CachedGuestRepository();
        $this->path = 'guests';
    }

    protected function validate(array $data): array
    {
        $name = $this->text($data['name'] ?? null);
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            json_error('Ошибка проверки данных', 422, ['name' => 'Введите от 3 до 120 символов']);
        }
        return ['name' => $name];
    }
}
