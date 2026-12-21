<?php
// bin/bench-async.php — сколько пользователь ждёт ответа: с очередью и без неё.
//
// Запуск (сервер и Redis должны работать; исходная база, один воркер):
//     php bin/bench-async.php                       # по 5 запросов на режим
//     php bin/bench-async.php --n=10 --url=http://127.0.0.1:8011
//
// Скрипт под именем Алексея меняет состояние выдачи №1 (каждое изменение запускает уведомление).
//   Режим «sync»: заголовок «X-Queue-Mode: sync» просит сервер выполнить уведомление прямо в запросе (так было бы без очереди).
//   Режим «async»: обычная работа: задача кладётся в очередь, ответ приходит сразу.
// Задачи, накопившиеся в очереди во время замера, потом выполнит воркер (или bin/reset-db.php их удалит).

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$options = getopt('', ['url::', 'n::']);
$base = rtrim((string) ($options['url'] ?? 'http://127.0.0.1:8011'), '/');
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
    return [$ms, $status, $m[1] ?? '-'];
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

$token = login($base, 'alexey@example.com');
if ($token === null) {
    fwrite(STDERR, "Не удалось войти. Запущен ли сервер ($base) и загружена ли база (php bin/reset-db.php)?\n");
    exit(2);
}

echo "Сервер: $base. Запросов на режим: $n. «Отправка уведомления» занимает " . config('queue')['notify_seconds'] . " с.\n\n";

$rows = [];
foreach (['sync' => ['X-Queue-Mode: sync'], 'async' => []] as $mode => $extra) {
    $times = [];
    for ($i = 0; $i < $n; $i++) {
        $status = ($i + ($mode === 'async' ? $n : 0)) % 2 === 0 ? 'returned' : 'issued';             // каждый раз другой статус: иначе уведомления не будет
        [$ms, $code, $job] = request('PATCH', $base . '/api/borrows/1', $token, ['status' => $status], $extra);
        if ($code !== 200 || ($mode === 'sync' ? $job !== 'sync' : in_array($job, ['-', 'sync'], true))) {
            fwrite(STDERR, "Проверьте исходное состояние выдачи и режим. PATCH вернул код $code\n");
            exit(2);
        }
        $times[] = $ms;
    }
    $rows[$mode] = $times;
    echo $mode . ' (мс): ' . implode(', ', array_map('round', $times)) . PHP_EOL;
    printf("режим %-5s: среднее %.0f мс, самый медленный %.0f мс, самый быстрый %.0f мс\n", $mode, array_sum($times) / $n, max($times), min($times));
}

$sync = array_sum($rows['sync']) / $n;
$async = array_sum($rows['async']) / $n;
echo "\n| Режим | Среднее время ответа, мс | Что происходит |\n|-------|-------------------------:|----------------|\n";
printf("| sync (без очереди) | %.0f | пользователь ждёт, пока отправится уведомление |\n", $sync);
printf("| async (с очередью) | %.0f | задача положена в очередь, ответ сразу, уведомление создаст воркер |\n", $async);
printf("\nОтвет с очередью быстрее в %.0f раз.\n", $sync / max(0.1, $async));

// Заказ отчёта: ответ приходит сразу, а сам отчёт готов позже. Для этого замера нужен запущенный воркер (php bin/worker.php).
echo "\nЗаказ отчёта (запустите воркер: php bin/worker.php):\n";
// Очередь одна, и отчёт встанет в её конец: сначала воркер должен разобрать уведомления, оставшиеся после замера выше
$waited = hrtime(true);
while (array_sum(array_intersect_key(App\Core\Queue::stats(), ['waiting' => 1, 'processing' => 1])) > 0 && (hrtime(true) - $waited) / 1e9 < 30) {
    usleep(200_000);
}
printf("очередь разобрана за %.0f мс (воркер выполнял накопившиеся уведомления)\n", (hrtime(true) - $waited) / 1e6);
$manager = login($base, 'vika@example.com');
$start = hrtime(true);
$ch = curl_init($base . '/api/reports');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}',
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $manager]]);
$report = json_decode((string) curl_exec($ch), true);

$answerMs = (hrtime(true) - $start) / 1e6;
printf("ответ на POST /api/reports: %.0f мс, статус %s\n", $answerMs, $report['status'] ?? '?');

$ready = null;
while ((hrtime(true) - $start) / 1e9 < 30) {                          // ждём готовности не дольше 30 секунд
    $state = json_decode((string) file_get_contents($base . '/api/reports/' . ($report['id'] ?? 0), false, stream_context_create(['http' => [
        'header' => 'Authorization: Bearer ' . $manager, 'ignore_errors' => true,
    ]])), true);
    if (in_array($state['status'] ?? '', ['done', 'failed'], true)) {
        $ready = (hrtime(true) - $start) / 1e6;
        break;
    }
    usleep(200_000);
}
if ($ready === null || $state['status'] !== 'done') {
    echo "отчёт не готов\n";
} else {
    printf("отчёт готов (статус %s) через %.0f мс после заказа: всё это время пользователь мог работать дальше\n", $state['status'], $ready);
}
