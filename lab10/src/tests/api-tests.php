<?php
// tests/api-tests.php — автоматические тесты API (комплексная проверка серверной части).
//
// Запуск (сервер должен быть запущен: php -S 127.0.0.1:8010 -t public):
//     php tests/api-tests.php
//     php tests/api-tests.php http://127.0.0.1:8010     # другой адрес сервера
//
// Тест — это запрос и проверка ответа. Каждая проверка печатает PASS (прошла) или FAIL (не прошла) и пояснение.
// В начале база данных возвращается к исходному состоянию (bin/reset-db.php), поэтому тесты можно запускать сколько угодно раз.
// Код завершения 0 — все проверки прошли, 1 — есть ошибки (удобно для автоматического запуска).

declare(strict_types=1);

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8010', '/');
if (!preg_match('~^http://(?:127\.0\.0\.1|localhost):[0-9]+$~D', $base)) {
    exit("Укажите локальный адрес учебного сервера.\n");
}
$root = dirname(__DIR__);

// ---------------------------------------------------------------------
// Инструменты теста (ГОТОВО)
// ---------------------------------------------------------------------

// Отправляет запрос. Возвращает ['status' => 200, 'headers' => [...], 'json' => [...], 'body' => '...'].
function call(string $method, string $path, ?array $body = null, ?string $token = null, ?string $rawBody = null, array $extra = []): array
{
    global $base;
    $headers = array_merge(['Accept: application/json'], $extra);
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $content = $rawBody ?? ($body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE) : null);
    if ($content !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    $context = stream_context_create(['http' => [
        'method' => $method, 'header' => implode("\r\n", $headers), 'content' => $content ?? '',
        'ignore_errors' => true,                           // коды 4xx и 5xx — это тоже ответ, а не сбой
        'timeout' => 10,
    ]]);
    $text = @file_get_contents($base . $path, false, $context);
    if ($text === false) {
        fwrite(STDERR, "Не удалось подключиться к $base. Запущен ли сервер (php -S 127.0.0.1:8010 -t public)?\n");
        exit(2);
    }
    $status = 0;
    $responseHeaders = [];
    $headersReceived = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : get_defined_vars()['http_response_header'];
    foreach ($headersReceived as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
            $status = (int) $m[1];
        } elseif (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $responseHeaders[strtolower(trim($name))] = trim($value);
        }
    }
    return ['status' => $status, 'headers' => $responseHeaders, 'json' => json_decode($text, true), 'body' => $text];
}

// Входит в систему и возвращает токен.
function login(string $email, string $password = '123456'): string
{
    $r = call('POST', '/api/auth/login', ['email' => $email, 'password' => $password]);
    return $r['json']['token'] ?? '';
}

$passed = 0;
$failed = 0;

// Одна проверка: $ok — условие, $name — что проверяем, $details — что получили (печатается при ошибке).
function check(string $name, bool $ok, string $details = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  PASS  $name\n";
    } else {
        $failed++;
        echo "  FAIL  $name" . ($details !== '' ? "  ($details)" : '') . "\n";
    }
}

// Проверка кода ответа: expectStatus('POST /api/bookings без токена', 401, $response)
function expectStatus(string $name, int $expected, array $r): void
{
    check($name . ' → ' . $expected, $r['status'] === $expected, 'получен код ' . $r['status']);
}

function section(string $title): void
{
    echo "\n$title\n";
}

// Список записей из ответа. Если сервер ответил ошибкой (объект {"error": ...}), вернёт пустой массив,
// чтобы тест просто не прошёл, а не завершился аварийно.
function rows(array $r): array
{
    return is_array($r['json']) && array_is_list($r['json']) ? $r['json'] : [];
}

// Проверки изменяют только восстановленную учебную базу.
function resetDemo(): void
{
    global $root;
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/reset-db.php'), $code);
    if ($code !== 0) {
        exit(2);
    }
}

resetDemo();
define('BASE_PATH', $root);
define('APP_PATH', $root . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';
$db = App\Core\Database::connection();
$path = '/api/bookings';
section('1. Вход и права');
expectStatus('Без токена', 401, call('GET', $path));
expectStatus('Повреждённый токен', 401, call('GET', $path, null, 'bad'));
expectStatus('Неверный пароль', 401, call('POST', '/api/auth/login', ['email'=>'admin@example.com','password'=>'0']));
$r = call('POST', '/api/auth/login', ['email'=>'admin@example.com','password'=>'123456']);
expectStatus('Вход администратора', 200, $r);
$admin = $r['json']['token'] ?? '';
check('Срок 2 часа и 64 символа', strlen($admin) === 64 && abs(strtotime($r['json']['expires_at']) - time() - 7200) < 10);
$me = call('GET', '/api/auth/me', null, $admin);
check('Текущий пользователь', $me['status'] === 200 && $me['json']['role'] === 'admin');
check('Секреты исключены', !preg_match('/password|token_hash/', $r['body'] . $me['body']));
check('Хеши обоих паролей', $db->query('SELECT count(*) FROM users')->fetchColumn() === 2 &&
    !array_filter($db->query('SELECT password_hash FROM users')->fetchAll(PDO::FETCH_COLUMN),
        fn($h) => !password_verify('123456', $h)));
check('В базе SHA-256 токена', $db->query('SELECT token_hash FROM auth_tokens')->fetchColumn() === hash('sha256', $admin));
$op = login('operator@example.com');
expectStatus('Оператор читает номера', 200, call('GET', '/api/rooms', null, $op));
expectStatus('Оператор не удаляет', 403, call('DELETE', "$path/1", null, $op));
expectStatus('Оператор не меняет тариф', 403, call('PATCH', '/api/rooms/1', ['nightly_rate'=>1], $op));
expectStatus('Связанный номер', 409, call('DELETE', '/api/rooms/1', null, $admin));

section('2. Бронирования');
check('Исходный список', count(rows(call('GET', $path, null, $op))) === 5);
expectStatus('Нет записи', 404, call('GET', "$path/999", null, $op));
expectStatus('Повреждённый JSON', 400, call('POST', $path, null, $op, '{'));
$data = ['guest_id'=>1, 'room_id'=>1, 'check_in'=>'2027-03-02', 'check_out'=>'2027-03-06'];
foreach (['room_id'=>'1', 'guest_id'=>999, 'check_in'=>'2027-02-29', 'check_out'=>'2027-03-02', 'status'=>'x'] as $key=>$bad) {
    $r = call('POST', $path, [$key=>$bad] + $data, $op);
    check("422 для $key", $r['status'] === 422 && isset($r['json']['errors'][$key]));
}
$r = call('POST', $path, $data, $op);
expectStatus('Создание оператором', 201, $r);
$id = $r['json']['id'];
check('Чтение и JOIN', call('GET', "$path/$id", null, $op)['json']['guest_name'] === 'Петрова Анна Сергеевна');
expectStatus('Пересечение дат', 409, call('POST', $path, $data, $op));
expectStatus('Соседние интервалы', 201, call('POST', $path, ['check_in'=>'2027-03-06','check_out'=>'2027-03-07'] + $data, $op));
expectStatus('PUT', 200, call('PUT', "$path/$id", $data, $op));
check('PATCH', call('PATCH', "$path/$id", ['status'=>'done'], $op)['json']['status'] === 'done');
$r = call('GET', "$path?sort=-id&status=done&q=" . rawurlencode('петрова'), null, $op);
check('Поиск, фильтр и сортировка', array_column(rows($r), 'id') === [$id,1]);
$r = call('GET', "$path?q=" . rawurlencode("' OR 1=1 --"), null, $op);
check('Поиск обрабатывает SQL как текст', $r['status'] === 200 && $r['json'] === []);
expectStatus('Недопустимая сортировка', 400, call('GET', "$path?sort=other", null, $op));
expectStatus('Удаление', 204, call('DELETE', "$path/$id", null, $admin));
expectStatus('Повторное удаление', 404, call('DELETE', "$path/$id", null, $admin));

section('4. Кеширование HotelManage');
use App\Core\Cache;

Cache::flushApp();
$redis = Cache::redis();
check('Подключение Redis', $redis !== null && (bool)$redis->ping());
if (!$redis) {
    fwrite(STDERR, "Запустите Redis для остальных проверок\n");
    exit(2);
}
$get = fn(string $url) => call('GET', $url, null, $admin);
$source = fn(array $r) => $r['headers']['x-cache'] ?? '';
$rev = fn() => Cache::version('bookings:version');

$a = $get('/api/rooms');
$b = $get('/api/rooms');
check('Справочник MISS', $source($a) === 'MISS');
check('Справочник HIT', $source($b) === 'HIT');
check('Одинаковые данные', $a['status'] === 200 && count(rows($a)) === 3 && $a['body'] === $b['body']);
$key = 'rooms:all:v' . Cache::version('rooms:version');
check('В Redis есть ключ справочника', (bool)$redis->exists($key));
$ttl = $redis->ttl($key);
check('TTL номеров 1–300 с', $ttl > 0 && $ttl <= 300);
Cache::set('test:short', 42, 1);
sleep(2);
check('Истечение TTL и повторная загрузка', Cache::remember('test:short', 1, fn() => 43) === 43 && Cache::status() === 'MISS');
foreach ([[], 0, false, 'строка'] as $i => $value) {
    Cache::set("test:value:$i", $value, 3);
    check('Тип ' . get_debug_type($value), Cache::remember("test:value:$i", 3, fn() => null) === $value && Cache::status() === 'HIT');
}
$redis->setex($key, 20, '{');
check('Повреждённый JSON', $source($get('/api/rooms')) === 'MISS');
$list = "$path?status=done&limit=2";
check('Список MISS', $source($get($list)) === 'MISS');
check('Порядок параметров', $source($get("$path?limit=2&status=done")) === 'HIT');
check('Другой фильтр', $source($get("$path?limit=2&status=new")) === 'MISS');
check('Другая страница', $source($get("$list&offset=2")) === 'MISS');
$before = $rev();
$get($path);
$r = call('POST', $path, ['check_in'=>'2028-01-02','check_out'=>'2028-01-04'] + $data, $admin);
$item = $path . '/' . $r['json']['id'];
check('Версия выросла после POST', $rev() > $before && $redis->ttl('bookings:version') === -1);
check('POST сбросил список', $source($get($path)) === 'MISS');
check('Карточка MISS и HIT', $source($get($item)) === 'MISS' && $source($get($item)) === 'HIT');
$report = '/api/reports/summary';
check('Сводка MISS и HIT', $source($get($report)) === 'MISS' && $source($get($report)) === 'HIT');
check('Сводка закрыта для оператора', call('GET', $report, null, $op)['status'] === 403);
check('Прогретые данные без токена закрыты', call('GET', $item)['status'] === 401);
call('PATCH', $item, ['status'=>'done'], $admin);
$r = $get($item);
check('PATCH обновил карточку', $source($r) === 'MISS' && $r['json']['status'] === 'done');
check('PATCH сбросил список', $source($get($path)) === 'MISS');
check('PATCH сбросил сводку', $source($get($report)) === 'MISS');
call('DELETE', $item, null, $admin);
$r = $get($item);
check('DELETE удалил карточку', $r['status'] === 404 && $source($r) !== 'HIT');
check('DELETE сбросил список', $source($get($path)) === 'MISS');
$get('/api/rooms');
$r = call('GET', '/api/rooms', null, $admin, null, ['X-Cache-Mode: off']);
check('Обход зависит от debug', $source($r) === (config('debug') ? 'BYPASS' : 'HIT'));
$get("$path/1");
call('PATCH', '/api/rooms/3', ['title'=>'Семейный плюс'], $admin);
check('Переименование номера', $source($get('/api/rooms')) === 'MISS' && $get("$path/1")['json']['room_title'] === 'Семейный плюс');
call('PATCH', '/api/guests/1', ['name'=>'Соколова Дарья'], $admin);
check('Переименование гостя', $get("$path/1")['json']['guest_name'] === 'Соколова Дарья');
section('5. Завершение сеанса');
expectStatus('Выход', 204, call('POST', '/api/auth/logout', null, $admin));
expectStatus('Отозванный токен', 401, call('GET', $path, null, $admin));
$db->exec("UPDATE auth_tokens SET expires_at = now() - interval '1 minute'");
expectStatus('Просроченный токен', 401, call('GET', $path, null, $op));
resetDemo();
echo "\nИтого: $passed прошло, $failed не прошло\n";
exit($failed === 0 ? 0 : 1);
