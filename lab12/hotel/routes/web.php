<?php
// routes/web.php — таблица маршрутов: «какой адрес — какой контроллер и метод».
// Переменная $router создаётся в public/index.php. Все маршруты готовы.

use App\Controllers\Api\AuthController;
use App\Controllers\HomeController;

$router->get('/', [HomeController::class, 'index']);       // главная отправляет в клиентское приложение /client/

// ---------- Вход и выход ----------
$router->post('/api/auth/login', [AuthController::class, 'login']);     // единственный адрес API без входа
$router->get('/api/auth/me', [AuthController::class, 'me']);
$router->post('/api/auth/logout', [AuthController::class, 'logout']);

$router->get('/api/bookings', [\App\Controllers\Api\BookingController::class, 'index']);
$router->post('/api/bookings', [\App\Controllers\Api\BookingController::class, 'store']);
$router->get('/api/bookings/{id}', [\App\Controllers\Api\BookingController::class, 'show']);
$router->put('/api/bookings/{id}', [\App\Controllers\Api\BookingController::class, 'update']);
$router->patch('/api/bookings/{id}', [\App\Controllers\Api\BookingController::class, 'update']);
$router->delete('/api/bookings/{id}', [\App\Controllers\Api\BookingController::class, 'destroy']);
$router->get('/api/rooms', [\App\Controllers\Api\RoomController::class, 'index']);
$router->post('/api/rooms', [\App\Controllers\Api\RoomController::class, 'store']);
$router->get('/api/rooms/{id}', [\App\Controllers\Api\RoomController::class, 'show']);
$router->put('/api/rooms/{id}', [\App\Controllers\Api\RoomController::class, 'update']);
$router->patch('/api/rooms/{id}', [\App\Controllers\Api\RoomController::class, 'update']);
$router->delete('/api/rooms/{id}', [\App\Controllers\Api\RoomController::class, 'destroy']);
$router->get('/api/guests', [\App\Controllers\Api\GuestController::class, 'index']);
$router->post('/api/guests', [\App\Controllers\Api\GuestController::class, 'store']);
$router->get('/api/guests/{id}', [\App\Controllers\Api\GuestController::class, 'show']);
$router->put('/api/guests/{id}', [\App\Controllers\Api\GuestController::class, 'update']);
$router->patch('/api/guests/{id}', [\App\Controllers\Api\GuestController::class, 'update']);
$router->delete('/api/guests/{id}', [\App\Controllers\Api\GuestController::class, 'destroy']);
$router->get('/api/reports/summary', [\App\Controllers\Api\ReportApiController::class, 'summary']);

$router->get('/api/events', [\App\Controllers\Api\EventApiController::class, 'index']);
