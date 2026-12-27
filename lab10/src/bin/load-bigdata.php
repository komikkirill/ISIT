<?php
declare(strict_types=1);

// reset-db проверяет имя учебной базы до любых изменений.
require __DIR__ . '/reset-db.php';
$start = hrtime(true);
$pdo->exec(file_get_contents(BASE_PATH . '/sql/bigdata.sql'));
App\Core\Cache::flushApp();
printf("Загрузка за %.2f с\n", (hrtime(true) - $start) / 1e9);
foreach (['rooms', 'guests', 'bookings'] as $table) {
    printf("%s: %d\n", $table, $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn());
}
