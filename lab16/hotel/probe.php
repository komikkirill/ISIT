<?php
declare(strict_types=1);

// Выполняется из отдельной копии lab12/hotel. Данные генерируются только в выделенной БД.
define('BASE_PATH', getcwd());
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\Database;
use App\Core\Queue;

$pg = Database::connection();
if ($pg->query('SELECT current_database()')->fetchColumn() !== 'hotel12_16') {
    throw new RuntimeException('Выберите отдельную учебную базу hotel12_16');
}
foreach (['rooms','guests','bookings','booking_events','events','users'] as $name) {
    $count = $pg->query("SELECT count(*) FROM $name")->fetchColumn();
    echo "$name: $count\n";
}
Queue::redis()->ping();
echo "Redis PONG\n";
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8074/api', '/');
if (!preg_match('~^http://127\\.0\\.0\\.1:[0-9]+/api$~', $base)) {
    throw new InvalidArgumentException('Используйте локальный учебный сервер');
}
function fetchHotel(string $path, string $token = '', ?array $payload = null): array
{
    global $base;
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
    ]);
    if ($payload !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
    }
    $start = hrtime(true);
    $answer = curl_exec($curl);
    $elapsed = (hrtime(true) - $start) / 1e6;
    if (curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200 || $answer === false) {
        throw new RuntimeException('Ошибка запроса ' . $path . ', HTTP ' . curl_getinfo($curl, CURLINFO_RESPONSE_CODE));
    }
    return [$elapsed, json_decode($answer, true, 512, JSON_THROW_ON_ERROR), strlen($answer)];
}
$email = getenv('HOTEL_USER') ?: 'admin@example.com';
$password = getenv('HOTEL_DEMO_PASSWORD');
if (!$password) {
    throw new RuntimeException('Требуется учебный пароль HOTEL_DEMO_PASSWORD');
}
$token = fetchHotel('/auth/login', '', ['email' => $email, 'password' => $password])[1]['token'];
$index = 'idx_lab16_booking_status_arrival';
$pg->beginTransaction();
try {
    if ((int) $pg->query('SELECT count(*) FROM bookings')->fetchColumn() > 100) {
        throw new RuntimeException('Для начала нужна чистая учебная база');
    }
    $pg->exec("INSERT INTO bookings(room_id,guest_id,check_in,check_out,status)
        SELECT 1,1,date '2026-01-01' + g,date '2026-01-02' + g,
        CASE WHEN g%1000=0 THEN 'new' ELSE 'done' END FROM generate_series(1,100000) g");
    $pg->exec('ANALYZE bookings');
    $pg->commit();
} catch (Throwable $e) {
    $pg->rollBack();
    throw $e;
}
$path = '/bookings?status=new&sort=check_in&limit=50';
$plan = "EXPLAIN (ANALYZE, TIMING OFF) SELECT b.id FROM bookings b WHERE b.status='new' ORDER BY b.check_in, b.id DESC LIMIT 50";
foreach (['before','after'] as $phase) {
    if ($phase === 'after') {
        $pg->exec("CREATE INDEX $index ON bookings(status,check_in,id DESC)");
        $pg->exec('ANALYZE bookings');
    }
    $times = [];
    for ($i = 0; $i <= 15; $i++) {
        App\Core\Cache::flushApp();
        [$duration, $data, $bytes] = fetchHotel($path, $token);
        if (count($data) !== 50 || array_unique(array_column($data, 'status')) !== ['new']) {
            throw new RuntimeException('Неверная выборка');
        }
        if ($i === 0 && $phase === 'before') {
            $reference = $data;
        }
        if ($data !== $reference) {
            throw new RuntimeException('Состав или порядок изменились');
        }
        if ($i > 0) {
            $times[] = $duration;
        }
    }
    sort($times);
    printf("%s GET %s  n=15  avg=%.2f ms  p95=%.2f ms  bytes=%d\n", $phase, $path, array_sum($times) / count($times), $times[14], $bytes);
    echo implode("\n", $pg->query($plan)->fetchAll(PDO::FETCH_COLUMN)) . "\n";
}
