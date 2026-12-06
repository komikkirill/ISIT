<?php
declare(strict_types=1);
// Параметры подключения libpq берёт из PGHOST, PGPORT, PGDATABASE, PGUSER и PGPASSWORD.
$bookingId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($bookingId === false) {
    fwrite(STDERR, "Укажите положительный идентификатор брони.\n");
    exit(2);
}
$db = new PDO('pgsql:application_name=lab8_pdo', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$query = $db->prepare('SELECT b.id, b.room_id, g.name AS guest_name,
    b.check_in, b.check_out, b.status FROM hotel_lab8.bookings b
    JOIN hotel_lab8.guests g ON g.id=b.guest_id WHERE b.id=:id');
$query->execute(['id' => $bookingId]);
echo json_encode($query->fetch(PDO::FETCH_ASSOC) ?: null,
    JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
