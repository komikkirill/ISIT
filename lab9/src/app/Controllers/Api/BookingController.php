<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\BookingRepository;
use App\Models\GuestRepository;
use App\Models\RoomRepository;
use DomainException;

final class BookingController extends ResourceController
{
    private const STATUSES = ['new', 'in_progress', 'done'];

    public function __construct()
    {
        $this->repo = new BookingRepository();
        $this->path = 'bookings';
    }

    public function index(): void
    {
        $status = $_GET['status'] ?? '';
        $q = $_GET['q'] ?? '';
        $sort = $_GET['sort'] ?? '-id';
        if (!is_string($q) || !is_string($sort) || ($status !== '' && !in_array($status, self::STATUSES, true))) {
            json_error('Проверьте параметры списка', 400);
        }
        try {
            json_response($this->repo->search($status, trim($q), $sort));
        } catch (DomainException $e) {
            json_error($e->getMessage(), 400);
        }
    }

    public function store(): void
    {
        $this->save(null, json_input());
    }

    public function update(string $id): void
    {
        $old = $this->record($id);
        $data = json_input();
        if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {
            unset($old['guest_name']);
            if (array_key_exists('guest_name', $data)) {
                unset($old['guest_id']);
            }
            $data += $old;
        }
        $this->save((int)$id, $data);
    }

    private function save(?int $id, array $data): void
    {
        try {
            $row = $this->repo->save($id, $this->validate($data));
        } catch (DomainException $e) {
            json_error($e->getMessage(), 409);
        }
        if ($id === null) {
            header('Location: /api/bookings/' . $row['id']);
        }
        json_response($row, $id === null ? 201 : 200);
    }

    protected function validate(array $data): array
    {
        $errors = [];
        $room = $data['room_id'] ?? null;
        $guest = $data['guest_id'] ?? null;
        $name = $this->text($data['guest_name'] ?? null);
        $status = array_key_exists('status', $data) ? $data['status'] : 'new';
        if (!is_int($room) || $room < 1 || $room > 2147483647 || !(new RoomRepository())->find($room)) {
            $errors['room_id'] = 'Выберите существующий номер';
        }
        if ($guest !== null) {
            if ($name !== '' || !is_int($guest) || $guest < 1 || $guest > 2147483647 || !(new GuestRepository())->find($guest)) {
                $errors['guest_id'] = 'Выберите гостя из списка или введите новое имя';
            }
        } elseif (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            $errors['guest_name'] = 'Введите ФИО от 3 до 120 символов';
        }
        foreach (['check_in', 'check_out'] as $key) {
            $date = $data[$key] ?? '';
            if (!is_string($date) || !preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $date, $m)
                || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                $errors[$key] = 'Укажите дату в формате ГГГГ-ММ-ДД';
            }
        }
        if (!isset($errors['check_in']) && !isset($errors['check_out']) && $data['check_in'] >= $data['check_out']) {
            $errors['check_out'] = 'Выезд должен быть позже заезда';
        }
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'] = 'Выберите статус';
        }
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }
        return ['room_id' => $room, 'check_in' => $data['check_in'], 'check_out' => $data['check_out'],
                'status' => $status] + ($guest === null ? ['guest_name' => $name] : ['guest_id' => $guest]);
    }
}
