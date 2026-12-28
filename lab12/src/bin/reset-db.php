<?php
// bin/reset-db.php — возвращает базу данных к исходному состоянию: выполняет sql/schema.sql и sql/seed.sql.
// Запуск:  php bin/reset-db.php
// Тесты и эксперименты меняют данные; после них базу удобно вернуть одной командой.
// Внимание: учебные таблицы library12 удаляются и создаются заново.

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$pdo = App\Core\Database::connection();
if ($pdo->query('SELECT current_database()')->fetchColumn() !== 'library12') {
    throw new RuntimeException('Сброс разрешён только в базе library12');
}
foreach (['schema', 'seed'] as $name) {
    $pdo->exec(file_get_contents(BASE_PATH . '/sql/' . $name . '.sql'));   // exec выполняет весь файл целиком
    echo 'выполнен sql/' . $name . '.sql' . PHP_EOL;
}
App\Core\Cache::flushApp();
try {
    App\Core\Queue::flush();
    echo 'очередь задач очищена' . PHP_EOL;
} catch (Throwable $e) {
    echo 'очередь не очищена (Redis недоступен)' . PHP_EOL;
}
foreach (glob(BASE_PATH . '/storage/reports/report-*.csv*') ?: [] as $file) {
    unlink($file);
}
