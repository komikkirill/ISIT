<?php
// Сверка дневных объёмов и дубликатов без изменения таблиц.
declare(strict_types=1);

use App\Core\ClickHouse;
use App\Core\Database;

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

try {
    $stmt = Database::connection()->query(
        "SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day, count(*) AS total
         FROM events GROUP BY day ORDER BY day"
    );
    $pg = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $ch = array_column(ClickHouse::query(
        'SELECT toDate(occurred_at) AS day, count() AS total, uniqExact(id) AS ids
         FROM events GROUP BY day ORDER BY day'
    ), null, 'day');
    $days = array_keys($pg + $ch);
    sort($days);
    $diff = 0;
    echo "День UTC     PostgreSQL  ClickHouse  Уникальные id\n";
    foreach ($days as $day) {
        $source = (int) ($pg[$day] ?? 0);
        $copy = (int) ($ch[$day]['total'] ?? 0);
        $unique = (int) ($ch[$day]['ids'] ?? 0);
        $ok = $source === $copy && $copy === $unique;
        printf("%s %11d %11d %14d %s\n", $day, $source, $copy, $unique, $ok ? 'OK' : 'DIFF');
        if (!$ok) {
            $diff++;
        }
    }
    printf("Дней: %d, расхождений: %d, событий в PostgreSQL: %d\n", count($days), $diff, array_sum($pg));
    exit($diff === 0 ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, "Сверка не завершена: " . $e->getMessage() . PHP_EOL);
    exit(2);
}
