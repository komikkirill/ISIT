<?php
declare(strict_types=1);

namespace App\Models;

use DomainException;
use Throwable;

final class BookingRepository extends PgRepository
{
    protected string $table = 'bookings';
    protected string $columns = 'id, room_id, guest_id, check_in, check_out, status';
    private const LIST_SQL = 'SELECT b.*, g.name AS guest_name, r.title AS room_title
        FROM bookings b JOIN guests g ON b.guest_id = g.id JOIN rooms r ON b.room_id = r.id';

    public function find(int $id): ?array
    {
        $stmt = $this->pdo()->prepare(self::LIST_SQL . ' WHERE b.id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function search(string $status, string $q, string $sort): array
    {
        $order = ['-id' => 'b.id DESC', 'id' => 'b.id', 'check_in' => 'b.check_in',
                  '-check_in' => 'b.check_in DESC', 'guest_name' => 'g.name'];
        if (!isset($order[$sort])) {
            throw new DomainException('Неизвестный порядок сортировки');
        }
        $sql = self::LIST_SQL . ' WHERE true';
        $params = [];
        if ($status !== '') {
            $sql .= ' AND b.status = :status';
            $params['status'] = $status;
        }
        if ($q !== '') {
            $sql .= " AND concat_ws(' ', g.name, r.title, b.room_id) ILIKE :query";
            $params['query'] = '%' . addcslashes($q, '%_\\') . '%';
        }
        $stmt = $this->pdo()->prepare($sql . ' ORDER BY ' . $order[$sort] . ', b.id DESC');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Блокировка номера сериализует проверки пересечений при одновременных запросах.
    public function save(?int $id, array $fields): array
    {
        $db = $this->pdo();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT id FROM rooms WHERE id = ? FOR UPDATE');
            $stmt->execute([$fields['room_id']]);
            if ($fields['status'] !== 'done') {
                $stmt = $db->prepare("SELECT 1 FROM bookings WHERE room_id = ? AND id <> ?
                    AND status <> 'done' AND check_in < ? AND check_out > ?");
                $stmt->execute([$fields['room_id'], $id ?? 0, $fields['check_out'], $fields['check_in']]);
                if ($stmt->fetchColumn()) {
                    throw new DomainException('На эти даты номер уже занят');
                }
            }
            if (isset($fields['guest_name'])) {
                $guest = (new GuestRepository())->add(['name' => $fields['guest_name']]);
                $fields['guest_id'] = $guest['id'];
                unset($fields['guest_name']);
            }
            $row = $id === null ? $this->add($fields) : $this->update($id, $fields);
            if (!$row) {
                throw new DomainException('Бронь уже удалена');
            }
            $result = $this->find($row['id']);
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
