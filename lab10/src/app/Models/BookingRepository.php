<?php
declare(strict_types=1);

namespace App\Models;

use DomainException;
use Throwable;

class BookingRepository extends PgRepository
{
    protected string $table = 'bookings';
    protected string $columns = 'id, room_id, guest_id, check_in, check_out, status';
    private const FIELDS = 'SELECT b.*, g.name AS guest_name, r.title AS room_title';
    private const JOINS = ' FROM bookings b JOIN guests g ON b.guest_id = g.id JOIN rooms r ON b.room_id = r.id';

    public function find(int $id): ?array
    {
        return $this->readBooking($id);
    }

    private function readBooking(int $id): ?array
    {
        $stmt = $this->pdo()->prepare(self::FIELDS . self::JOINS . ' WHERE b.id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function search(string $status, string $q, string $sort, ?int $room = null, int $limit = 100, int $offset = 0): array
    {
        $order = ['-id' => 'b.id DESC', 'id' => 'b.id', 'check_in' => 'b.check_in',
                  '-check_in' => 'b.check_in DESC', 'guest_name' => 'g.name'];
        if (!isset($order[$sort])) {
            throw new DomainException('Неизвестный порядок сортировки');
        }
        $sql = ' WHERE true';
        $params = [];
        if ($status !== '') {
            $sql .= ' AND b.status = :status';
            $params['status'] = $status;
        }
        if ($q !== '') {
            $sql .= " AND (b.guest_id IN (SELECT id FROM guests WHERE name ILIKE :query)
                OR b.room_id IN (SELECT id FROM rooms WHERE concat_ws(' ', title, id) ILIKE :room_query))";
            $params['room_query'] = $params['query'] = '%' . addcslashes($q, '%_\\') . '%';
        }
        if ($room !== null) {
            $sql .= ' AND b.room_id = :room';
            $params['room'] = $room;
        }
        $count = $this->pdo()->prepare('SELECT COUNT(*) FROM bookings b' . $sql);
        $count->execute($params);
        $stmt = $this->pdo()->prepare(self::FIELDS . self::JOINS . $sql . ' ORDER BY ' . $order[$sort] . ', b.id DESC LIMIT :limit OFFSET :offset');
        $stmt->execute($params + ['limit' => $limit, 'offset' => $offset]);
        return ['rows' => $stmt->fetchAll(), 'total' => (int)$count->fetchColumn()];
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
            $result = $this->readBooking($row['id']);
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
