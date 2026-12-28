<?php
// bin/init-db.php — создаёт таблицы и тестовые данные, ЕСЛИ базы ещё нет (лабораторная работа №16).
//
// Отличие от bin/reset-db.php: reset-db всегда начинает с нуля и удаляет все данные, а init-db ничего не трогает, если таблицы уже есть.
// Поэтому его безопасно запускать при каждом старте приложения (так делают контейнеры app и worker в docker-compose.yml):
// на «чистом» компьютере система сама создаст базу, а при повторном запуске сохранит то, что в ней накопилось.
// Запуск:  php bin/init-db.php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

// 1. База после запуска контейнера отвечает не сразу: ждём её до 30 секунд (ГОТОВО)
$pdo = null;
for ($try = 1; $try <= 30; $try++) {
    try {
        $pdo = App\Core\Database::connection();
        break;
    } catch (Throwable $e) {
        echo "ждём PostgreSQL ($try из 30): " . $e->getMessage() . PHP_EOL;
        sleep(1);
    }
}
if ($pdo === null) {
    echo 'PostgreSQL не отвечает. Проверьте: docker compose ps, переменные DB_HOST и DB_PORT.' . PHP_EOL;
    exit(1);
}

// 2. Приложение и воркер стартуют одновременно, и оба вызывают этот скрипт. Блокировка (advisory lock) пускает по одному:
//    второй дождётся, пока первый создаст таблицы, и увидит, что всё уже готово (ГОТОВО)
$pdo->beginTransaction();
try {
    $pdo->query('SELECT pg_advisory_xact_lock(16)');
    $tables = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public'")->fetchAll(PDO::FETCH_COLUMN);
    // В учебном образе признак первого запуска — отсутствие users.
    if (in_array('users', $tables, true)) {
        echo "база уже создана: данные не тронуты\n";
    } elseif (array_diff($tables, ['projects', 'tasks', 'auth_tokens', 'notifications', 'report_requests', 'events', 'ai_jobs', 'events_big'])) {
        throw new RuntimeException('В public обнаружены сторонние таблицы. Проверьте DB_NAME и список таблиц.');
    } else {
        foreach (['schema', 'seed'] as $name) {
            $sql = file_get_contents(BASE_PATH . "/sql/$name.sql");
            if ($sql === false || trim($sql) === '') {
                throw new RuntimeException("Не прочитан sql/$name.sql");
            }
            $pdo->exec($sql);
        }
        echo "база создана\n";
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Не удалось подготовить базу: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
