<?php
// bin/reset-db.php — возвращает базу данных к исходному состоянию: выполняет sql/schema.sql и sql/seed.sql.
// Запуск:  php bin/reset-db.php
// Тесты и эксперименты меняют данные; после них базу удобно вернуть одной командой.
// Внимание: учебные таблицы library14 удаляются и создаются заново.

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$pdo = App\Core\Database::connection();
if ($pdo->query('SELECT current_database()')->fetchColumn() !== 'library14') {
    throw new RuntimeException('Сброс разрешён только в базе library14');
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

if (config('clickhouse')['enabled']) {
    try {
        App\Core\ClickHouse::execute('TRUNCATE TABLE IF EXISTS events');
        echo 'таблица events в ClickHouse очищена' . PHP_EOL;
    } catch (Throwable $e) {
        echo 'ClickHouse не очищен: ' . $e->getMessage() . PHP_EOL;
    }
    try {
        App\Core\Queue::redis()->del('export:scheduled', 'export:lock');
    } catch (Throwable $e) {
    }
}

if (config('search')['enabled']) {
    try {
        $result = App\Core\Search::reindexAll();
        echo 'индекс поиска перестроен (выдач: ' . $result['count'] . ')' . PHP_EOL;
    } catch (Throwable $e) {
        echo 'индекс поиска не обновлён: ' . $e->getMessage() . PHP_EOL;
    }
}
