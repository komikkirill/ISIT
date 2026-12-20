<?php
// bin/bench-async.php — сколько пользователь ждёт ответа: с очередью и без неё.
//
// Запуск (сервер и Redis должны работать, запустите отдельный воркер):
//     php bin/bench-async.php                       # по 5 запросов на режим
//     php bin/bench-async.php --n=10 --url=http://localhost:8000
//
// Скрипт под именем Игоря много раз меняет статус одной задачи (каждое изменение запускает уведомление).
//   Режим «sync»: заголовок «X-Queue-Mode: sync» просит сервер выполнить уведомление прямо в запросе (так было бы без очереди).
//   Режим «async»: обычная работа: задача кладётся в очередь, ответ приходит сразу.
// Перед следующим запросом дожидаемся результата предыдущего.

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$options = getopt('', ['url::', 'n::']);
$base = rtrim((string) ($options['url'] ?? 'http://localhost:8000'), '/');
$n = max(2, (int) ($options['n'] ?? 5));

// Один запрос. Возвращает [время в миллисекундах, код ответа, заголовок X-Job-Id]
function request(string $method, string $url, ?string $token, ?array $body = null, array $extra = []): array
{
    $headers = ['Accept: application/json', 'Content-Type: application/json', ...$extra];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 60,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body),
    ]);
    $start = hrtime(true);
    $response = curl_exec($ch);
    $ms = (hrtime(true) - $start) / 1e6;
    if ($response === false) {
        fwrite(STDERR, "Не удалось подключиться к $url. Запущен ли сервер?\n");
        exit(2);
    }
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $head = substr($response, 0, curl_getinfo($ch, CURLINFO_HEADER_SIZE));

    preg_match('/^x-job-id:\s*(\S+)/mi', $head, $m);
    return [$ms, $status, $m[1] ?? '-', json_decode(substr($response, strlen($head)), true)];
}

// Вход под участником: возвращает токен
function login(string $base, string $email): ?string
{
    $login = json_decode((string) @file_get_contents($base . '/api/auth/login', false, stream_context_create(['http' => [
        'method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => json_encode(['email' => $email, 'password' => '123456']),
        'ignore_errors' => true,
    ]])), true);
    return $login['token'] ?? null;
}

$token = login($base, 'igor@example.com');
if ($token === null) {
    fwrite(STDERR, "Не удалось войти. Запущен ли сервер ($base) и загружена ли база (php bin/reset-db.php)?\n");
    exit(2);
}

$pdo = App\Core\Database::connection();
$find = $pdo->prepare('SELECT count(*) FROM notifications WHERE job_id = ?');
$report = new App\Models\ReportRequestRepository();
echo "Серий на режим: $n. Все времена в мс.\n";
foreach (['PATCH', 'POST'] as $method) {
    $notify = $method === 'PATCH';
    $url = $base . ($notify ? '/api/tasks/2' : '/api/reports');
    foreach (['sync', 'async'] as $mode) {
        $times = $full = [];
        for ($i = 0; $i < $n; $i++) {
            $state = $pdo->query('SELECT status FROM tasks WHERE id=2')->fetchColumn();
            $body = $notify ? ['status' => $state === 'done' ? 'in_progress' : 'done'] : [];
            $start = hrtime(true);
            [$ms, $code, $job, $response] = request($method, $url, $token, $body,
                $mode === 'sync' ? ['X-Queue-Mode: sync'] : []);
            if ($code !== ($notify ? 200 : 202) || ($notify && ($job === '-' || ($job === 'sync') !== ($mode === 'sync')))) {
                throw new RuntimeException("Ошибка режима $mode, HTTP $code");
            }
            $times[] = $ms;
            if ($mode === 'sync') {
                if (!$notify && $response['status'] !== 'done') {
                    throw new RuntimeException('Включите debug для sync');
                }
                $full[] = $ms;
                continue;
            }
            do {
                usleep(10000);
                if ($notify) {
                    $find->execute([$job]);
                    $done = $find->fetchColumn() > 0;
                } else {
                    $done = $report->find($response['id'])['status'] === 'done';
                }
                $elapsed = (hrtime(true) - $start) / 1e6;
                if ($elapsed > 30000) {
                    throw new RuntimeException('Нет результата за 30 с. Проверьте воркер');
                }
            } while (!$done);
            $full[] = $elapsed;
        }
        $mean = array_sum($times) / $n;
        printf("%s %-5s HTTP %.2f   до результата %.2f\n", $method, $mode, $mean, array_sum($full) / $n);
        if ($mode === 'sync') {
            $sync = $mean;
        } else {
            printf("Ускорение %.2f раза, сокращение ожидания %.2f%%\n\n", $sync / $mean, 100 * (1 - $mean / $sync));
        }
    }
}
