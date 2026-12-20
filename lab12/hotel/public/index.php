<?php
// public/index.php — единая точка входа (front controller).
// Веб-сервер отправляет сюда все запросы, кроме файлов клиента из public/client/.

declare(strict_types=1);

ini_set('display_errors', '0');
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

// CORS: для клиента с другого адреса. Браузер перед «сложным» запросом присылает пробный запрос OPTIONS (preflight)
// и спрашивает, можно ли; отвечаем 204 с разрешающими заголовками (ГОТОВО).
if (is_api_request()) {
    header('X-Request-Id: ' . App\Core\Events::requestId());
    send_cors_headers();
    header('X-Cache: BYPASS');
    header('Cache-Control: no-store');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        no_content();
    }
}

$router = new App\Core\Router();
require BASE_PATH . '/routes/web.php';

try {
    // Охранник: весь API, кроме входа, доступен только с действительным токеном.
    // Проверка стоит здесь, в одном месте, чтобы нельзя было забыть защитить новый адрес.
    if (is_api_request() && !is_public_api()) {
        require_auth();                                    // нет токена — ответ 401, дальше код не идёт
    }
    $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
} catch (Throwable $e) {
    if ($e->getCode() !== '23503') {
        App\Core\Events::log('server_error', 'Ошибка обработки запроса', ['details' => [
            'class' => get_class($e), 'file' => basename($e->getFile()), 'line' => $e->getLine(),
            'method' => $_SERVER['REQUEST_METHOD'], 'path' => parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH),
            'code' => $e->getCode() === 503 ? 503 : 500,
        ]]);
    }
    if (is_api_request()) {
        if ($e->getCode() === 503) {                       // база данных недоступна (см. Database::connection)
            json_error($e->getMessage(), 503);
        }
        if ($e instanceof PDOException && $e->getCode() === '23503') {
            json_error('Запись связана с другими данными', 409);
        }
        error_log($e->getMessage());
        json_error('Внутренняя ошибка сервера', 500);
    }
    http_response_code(500);
    echo '<h1>500</h1><p>' . ('Внутренняя ошибка сервера') . '</p>';
}
