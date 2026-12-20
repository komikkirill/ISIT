<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\CachedRoomRepository;

final class RoomController extends ResourceController
{
    public function __construct()
    {
        $this->repo = new CachedRoomRepository();
        $this->path = 'rooms';
    }

    protected function validate(array $data): array
    {
        $title = $this->text($data['title'] ?? null);
        $rate = $data['nightly_rate'] ?? null;
        $description = $data['description'] ?? null;
        $errors = [];
        if ($title === '' || mb_strlen($title) > 120) {
            $errors['title'] = 'Укажите название до 120 символов';
        }
        if (!is_numeric($rate) || !preg_match('/^\d{1,8}(\.\d{1,2})?$/D', (string)$rate) || $rate <= 0) {
            $errors['nightly_rate'] = 'Укажите положительную цену с точностью до копеек';
        }
        if ($description !== null && !is_string($description)) {
            $errors['description'] = 'Ожидается текст';
        }
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }
        return ['title' => $title, 'description' => $description, 'nightly_rate' => $rate];
    }
}
