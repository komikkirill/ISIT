<?php
// Сравнение HTTP-запросов по методике bin/benchmark.php ЛР10.
declare(strict_types=1);

use App\Core\Cache;

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$options = getopt('', ['url:', 'n:', 'c:', 'rounds:', 'out:']);
$servers = explode(',', $options['url'] ?? 'http://127.0.0.1:8010');
foreach ($servers as $url) {
    if (!preg_match('~^http://(127\.0\.0\.1|localhost):\d+$~D', $url)) {
        throw new RuntimeException('Укажите локальные серверы ЛР10');
    }
}
$n = max(5, (int)($options['n'] ?? 50));
$c = max(1, min(16, (int)($options['c'] ?? 4)));
$rounds = max(1, (int)($options['rounds'] ?? 3));
$out = $options['out'] ?? 'measurements.json';
$scenarios = [
    'Номера' => '/rooms',
    'Карточка' => '/bookings/250000',
    'Последние 100' => '/bookings?sort=-id&limit=100',
    'Поиск по ФИО' => '/bookings?q=' . rawurlencode('Кузнецова'),
    'Сводка' => '/reports/summary',
    'Два фильтра' => '/bookings?room_id=17&status=done',
    'Сортировка' => '/bookings?sort=check_in&limit=50&offset=10000',
];

function handle(string $path, int $i, string $token, bool $off): CurlHandle
{
    global $servers;
    $ch = curl_init($servers[$i % count($servers)] . '/api' . $path);
    $headers = ['Content-Type: application/json'];
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($off) {
        $headers[] = 'X-Cache-Mode: off';
    }
    curl_setopt_array($ch, [CURLOPT_HTTPHEADER => $headers, CURLOPT_HEADER => true,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
    return $ch;
}

function sessionRequest(string $action, string $token = ''): string
{
    $ch = handle('/auth/' . $action, 0, $token, false);
    curl_setopt($ch, CURLOPT_HEADER, false);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $token ? '' : '{"email":"admin@example.com","password":"123456"}');
    $body = curl_exec($ch);
    if (curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== ($token ? 204 : 200)) {
        throw new RuntimeException('Не удалось выполнить ' . $action);
    }
    return $token ? '' : json_decode($body, true)['token'];
}

// Проверяем код, источник, весь JSON и счётчик. Ошибка прерывает серию.
function verify(CurlHandle $ch, string|false $raw, string $expected, ?string &$reference): void
{
    global $errors;
    $size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr((string)$raw, 0, $size);
    $body = substr((string)$raw, $size);
    preg_match('/^X-Cache:\s*(\w+)/mi', $headers, $cache);
    preg_match('/^X-Total-Count:\s*(\d+)/mi', $headers, $count);
    $digest = hash('sha256', ($count[1] ?? '') . ':' . $body);
    $reference ??= $digest;
    if (curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== 200 || ($cache[1] ?? '') !== $expected
        || $digest !== $reference || !is_array(json_decode($body, true))) {
        $errors++;
        throw new RuntimeException("Ошибка $errors. Ожидался $expected, получено " . ($cache[1] ?? '-') .
            ', HTTP ' . curl_getinfo($ch, CURLINFO_RESPONSE_CODE) . ', проверьте данные и debug');
    }
}

function single(string $path, string $expected, ?string &$reference, int $i = 0): float
{
    global $token;
    $ch = handle($path, $i, $token, $expected === 'BYPASS');
    $start = hrtime(true);
    $raw = curl_exec($ch);
    $ms = (hrtime(true) - $start) / 1e6;
    verify($ch, $raw, $expected, $reference);
    return $ms;
}

function parallel(string $path, string $expected, string $reference): array
{
    global $c, $token;
    $start = hrtime(true);
    $success = 0;
    do {
        $mh = curl_multi_init();
        $handles = [];
        for ($i = 0; $i < $c; $i++) {
            $ch = handle($path, $i, $token, $expected === 'BYPASS');
            $handles[] = $ch;
            curl_multi_add_handle($mh, $ch);
        }
        do {
            if (curl_multi_exec($mh, $running) !== CURLM_OK) {
                throw new RuntimeException('Ошибка curl_multi');
            }
            if ($running) {
                curl_multi_select($mh, 0.1);
            }
        } while ($running);
        foreach ($handles as $ch) {
            verify($ch, curl_multi_getcontent($ch), $expected, $reference);
            curl_multi_remove_handle($mh, $ch);
            $success++;
        }
        $seconds = (hrtime(true) - $start) / 1e9;
    } while ($seconds < 1 || $success < $c * 2);
    return ['requests' => $success, 'seconds' => $seconds, 'rps' => $success / $seconds];
}

function avg(array $values): float
{
    return array_sum($values) / count($values);
}

function p95(array $values): float
{
    sort($values, SORT_NUMERIC);
    return $values[(int)ceil(count($values) * 0.95) - 1];
}

if (!config('debug') || !Cache::redis()) {
    fwrite(STDERR, "Для замеров нужны Redis и APP_DEBUG=1\n");
    exit(2);
}
$db = App\Core\Database::connection();
if ($db->query('SELECT current_database()')->fetchColumn() !== 'hotel10'
    || (int)$db->query('SELECT COUNT(*) FROM bookings')->fetchColumn() < 500000) {
    throw new RuntimeException('Сначала выполните php bin/load-bigdata.php в hotel10');
}
$token = sessionRequest('login');
$errors = 0;
$rows = [];
try {
    for ($run = 1; $run <= $rounds; $run++) {
        echo "Прогон $run   N=$n   C=$c\n";
        echo "Сценарий | мс без / HIT | p95 без / HIT | MISS | RPS без / HIT | ускорение\n";
        foreach ($scenarios as $name => $path) {
            $reference = null;
            foreach ($servers as $i => $url) {
                single($path, 'BYPASS', $reference, $i);
            }
            $plain = $warm = [];
            for ($i = 0; $i < $n; $i++) {
                $plain[] = single($path, 'BYPASS', $reference);
            }
            $off = parallel($path, 'BYPASS', $reference);
            Cache::flushApp();
            $cold = single($path, 'MISS', $reference);
            for ($i = 0; $i < $n; $i++) {
                $warm[] = single($path, 'HIT', $reference);
            }
            $on = parallel($path, 'HIT', $reference);
            $rows[] = compact('run', 'name', 'path', 'plain', 'cold', 'warm', 'off', 'on', 'errors');
            printf("%s | %.2f / %.2f | %.2f / %.2f | %.2f | %.1f / %.1f | %.2fx\n",
                $name, avg($plain), avg($warm), p95($plain), p95($warm), $cold,
                $off['rps'], $on['rps'], avg($plain) / avg($warm));
            file_put_contents($out, json_encode(compact('n','c','servers','rows'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }
    }
    echo "Все серии: BYPASS, затем MISS и $n HIT. Ошибок: $errors\n";
} finally {
    sessionRequest('logout', $token);
}
