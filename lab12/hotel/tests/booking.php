<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\Database;
use App\Core\Queue;
use App\Jobs\Jobs;

function request(string $path, array $data, string $token = ''): array
{
    global $base;
    $ctx = stream_context_create(['http' => [
        'method' => $token ? 'PATCH' : 'POST',
        'header' => "Content-Type: application/json\r\nAuthorization: Bearer $token",
        'content' => json_encode($data),
    ]]);
    return json_decode(file_get_contents($base . $path, false, $ctx), true, 512, JSON_THROW_ON_ERROR);
}

function verify(bool $ok, string $name): void
{
    if (!$ok) {
        throw new RuntimeException($name);
    }
    echo "PASS $name\n";
}

$base = $argv[1] ?? 'http://127.0.0.1:8042/api';
$token = request('/auth/login', ['email' => 'operator@example.com', 'password' => '123456'])['token'];
$count = fn() => Database::connection()->query('SELECT count(*) FROM booking_events')->fetchColumn();
$row = request('/bookings/4', ['status' => 'in_progress'], $token);
verify($row['status'] === 'in_progress' && !$count(), 'Бронь изменена до записи события');
request('/bookings/4', ['status' => 'in_progress'], $token);
verify(Queue::stats()['waiting'] === 1, 'Повтор PATCH не создаёт второе событие');
$job = json_decode(Queue::redis()->lIndex('queue:default', 0), true);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/bin/worker.php') . ' --until-empty', $code);
verify(!$code && $count() === 1 && !array_sum(Queue::stats()), 'Воркер записал событие и подтвердил его');
Jobs::run($job);
verify($count() === 1, 'Повторная доставка безопасна');

function events(string $token, int $status): array
{
    global $base;
    $ch = curl_init($base . '/events?type=booking_updated');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ["Authorization: Bearer $token"],
        CURLOPT_TIMEOUT => 10,
    ]);
    $body = curl_exec($ch);
    verify(curl_getinfo($ch, CURLINFO_HTTP_CODE) === $status, "GET /events для роли, HTTP $status");
    return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
}

events($token, 403);
$admin = request('/auth/login', ['email' => 'admin@example.com', 'password' => '123456'])['token'];
$log = events($admin, 200);
verify(count($log) === 1 && $log[0]['entity_id'] === 4
    && $log[0]['details']['status'] === ['new', 'in_progress'], 'Одна смена статуса брони №4 в журнале');
