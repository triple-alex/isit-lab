<?php
// tests/api-tests.php — автоматические тесты API (комплексная проверка серверной части).
//
// Запуск (сервер должен быть запущен: php -S 127.0.0.1:8011 -t public):
//     php tests/api-tests.php
//     php tests/api-tests.php http://127.0.0.1:8011     # другой адрес сервера
//
// Тест — это запрос и проверка ответа. Каждая проверка печатает PASS (прошла) или FAIL (не прошла) и пояснение.
// В начале база данных возвращается к исходному состоянию (bin/reset-db.php), поэтому тесты можно запускать сколько угодно раз.
// Код завершения 0 — все проверки прошли, 1 — есть ошибки (удобно для автоматического запуска).

declare(strict_types=1);

use App\Core\Queue;

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8011', '/');
$root = dirname(__DIR__);

// ---------------------------------------------------------------------
// Инструменты теста (ГОТОВО)
// ---------------------------------------------------------------------

// Отправляет запрос. Возвращает ['status' => 200, 'headers' => [...], 'json' => [...], 'body' => '...'].
function call(string $method, string $path, ?array $body = null, ?string $token = null, ?string $rawBody = null, bool $bypass = false): array
{
    global $base;
    $headers = ['Accept: application/json'];
    if ($bypass) {
        $headers[] = 'X-Cache-Mode: off';
    }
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
    $stream = @fopen($base . $path, 'rb', false, $context);
    if ($stream === false) {
        fwrite(STDERR, "Не удалось подключиться к $base. Запущен ли сервер (php -S 127.0.0.1:8011 -t public)?\n");
        exit(2);
    }
    $text = stream_get_contents($stream);
    $lines = stream_get_meta_data($stream)['wrapper_data'];
    fclose($stream);
    $status = 0;
    $responseHeaders = [];
    foreach ($lines as $line) {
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

// Проверка кода ответа: expectStatus('POST /api/borrows без токена', 401, $response)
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


require $root . '/bin/reset-db.php';
$db = App\Core\Database::connection();

section('1. Вход и защита API');
foreach (['borrows', 'readers', 'books', 'auth/me'] as $path) {
    expectStatus("GET /api/$path без токена", 401, call('GET', "/api/$path"));
}
expectStatus('Неверный пароль', 401, call('POST', '/api/auth/login', ['email' => 'vika@example.com', 'password' => '000000']));
expectStatus('Пустые поля', 422, call('POST', '/api/auth/login', []));
expectStatus('Повреждённый JSON', 400, call('POST', '/api/auth/login', null, null, '{'));

$r = call('POST', '/api/auth/login', ['email' => 'vika@example.com', 'password' => '123456']);
expectStatus('Вход администратора', 200, $r);
$admin = $r['json']['token'] ?? '';
check('Срок действия два часа', abs(strtotime($r['json']['expires_at'] ?? '') - time() - 7200) < 10);
$me = call('GET', '/api/auth/me', null, $admin);
check('Профиль администратора без пароля и хеша', ($me['json']['role'] ?? '') === 'admin'
    && !str_contains($r['body'] . $me['body'], 'password'));
$hashes = $db->query('SELECT password_hash FROM users')->fetchAll(PDO::FETCH_COLUMN);
check('В базе два хеша паролей', count($hashes) === 2 && password_verify('123456', $hashes[0]) && password_verify('123456', $hashes[1]));
check('В базе только хеш токена', strlen($admin) === 64
    && $db->query('SELECT token_hash FROM auth_tokens')->fetchColumn() === hash('sha256', $admin));

section('2. Права и выборки');
$user = login('alexey@example.com');
expectStatus('Библиотекарь не удаляет выдачу', 403, call('DELETE', '/api/borrows/1', null, $user));
expectStatus('Библиотекарь не создаёт книгу', 403, call('POST', '/api/books', [], $user));
expectStatus('Библиотекарь не меняет читателя', 403, call('PATCH', '/api/readers/1', [], $user));
expectStatus('Читатель с выдачами', 409, call('DELETE', '/api/readers/1', null, $admin));
expectStatus('Книга с выдачами', 409, call('DELETE', '/api/books/1', null, $admin));
check('Семь выдач', count(rows(call('GET', '/api/borrows', null, $user))) === 7);
check('Выдачи читателя', count(rows(call('GET', '/api/readers/1/borrows', null, $user))) === 2);
check('Фильтр', array_column(rows(call('GET', '/api/borrows?reader_id=2&status=overdue', null, $user)), 'id') === [5, 2]);
$r = call('GET', '/api/borrows?q=' . rawurlencode("' OR 1=1 --"), null, $user);
check('Строка поиска передаётся параметром', $r['status'] === 200 && $r['json'] === []);
$r = call('DELETE', '/api/borrows', null, $admin);
check('Недопустимый метод и Allow', $r['status'] === 405 && isset($r['headers']['allow']));

section('3. Работа с выдачами');
$r = call('POST', '/api/borrows', ['reader_id' => 999], $user);
check('422 и ошибки трёх полей', $r['status'] === 422 && isset($r['json']['errors']['reader_id'], $r['json']['errors']['book_id'], $r['json']['errors']['due_date']));
$data = ['reader_id' => 1, 'book_id' => 2, 'due_date' => '2027-01-20'];
$r = call('POST', '/api/borrows', $data, $user);
expectStatus('POST /api/borrows', 201, $r);
$id = $r['json']['id'] ?? 0;
$url = "/api/borrows/$id";
check('Location и состояние', ($r['headers']['location'] ?? '') === $url && ($r['json']['status'] ?? '') === 'issued');
check('GET по номеру', (call('GET', $url, null, $user)['json']['book_title'] ?? '') === 'Капитанская дочка');
$data['reader_id'] = 2;
$data['status'] = 'issued';
expectStatus('PUT', 200, call('PUT', $url, $data, $user));
expectStatus('PATCH', 200, call('PATCH', $url, ['status' => 'returned'], $user));
$stmt = $db->prepare('SELECT reader_id, status FROM borrows WHERE id = ?');
$stmt->execute([$id]);
check('Изменения сохранены в PostgreSQL', $stmt->fetch() === ['reader_id' => 2, 'status' => 'returned']);
expectStatus('DELETE', 204, call('DELETE', $url, null, $admin));
expectStatus('Запись удалена', 404, call('GET', $url, null, $admin));

section('4. Справочники');
foreach (['books' => ['title' => 'Метель', 'author' => 'Александр Пушкин', 'year' => 1831, 'genre' => 'Повесть'],
          'readers' => ['name' => 'Тестовый читатель', 'card_number' => '009']] as $path => $fields) {
    $r = call('POST', "/api/$path", $fields, $admin);
    expectStatus("POST /api/$path", 201, $r);
    $url = "/api/$path/" . ($r['json']['id'] ?? 0);
    $changes = $path === 'books' ? ['year' => 1832] : ['card_number' => '010'];
    expectStatus("PATCH $url", 200, call('PATCH', $url, $changes, $admin));
    $item = call('GET', $url, null, $user);
    check("GET $url", $item['status'] === 200 && !array_diff_assoc(array_merge($fields, $changes), $item['json']));
    expectStatus("DELETE $url", 204, call('DELETE', $url, null, $admin));
}

section('5. Кеширование');
App\Core\Cache::flushApp();
$redis = App\Core\Cache::redis();
$mode = fn(array $r) => $r['headers']['x-cache'] ?? '';
$get = fn(string $path) => call('GET', '/api/' . $path, null, $admin);

$books = $get('books');
check('Первое чтение каталога даёт MISS', $mode($books) === 'MISS' && count(rows($books)) === 7);
$again = $get('books');
check('Повторное чтение даёт HIT и те же книги', $mode($again) === 'HIT' && rows($books) === rows($again));
$ttl = $redis?->ttl('books:all');
check('TTL каталога до 300 секунд', $ttl > 0 && $ttl <= 300);
$redis?->expire('books:all', 1);
sleep(2);
check('После истечения TTL получен MISS', $mode($get('books')) === 'MISS');
$off = call('GET', '/api/books', null, $admin, null, true);
check('Обход кеша даёт BYPASS и те же книги', $mode($off) === 'BYPASS' && rows($off) === rows($books));
check('Без токена кеш недоступен', call('GET', '/api/books')['status'] === 401);

$all = $get('borrows');
$byReader = $get('borrows?reader_id=2');
$late = $get('borrows?reader_id=2&status=overdue');
$search = $get('borrows?q=' . rawurlencode('Дубровский'));
check('Номер читателя входит в ключ', $mode($byReader) === 'MISS'
    && array_unique(array_column(rows($byReader), 'reader_id')) === [2]);
check('Состояние входит в ключ', $mode($late) === 'MISS' && array_column(rows($late), 'id') === [5, 2]);
check('Поиск имеет свой ключ', $mode($search) === 'MISS' && array_column(rows($search), 'book_title') === ['Дубровский']);
check('Порядок параметров не меняет ключ', $mode($get('borrows?status=overdue&reader_id=2')) === 'HIT');
check('Вложенный маршрут использует тот же список', $mode($get('readers/2/borrows')) === 'HIT');

$created = call('POST', '/api/borrows', $data, $admin);
$id = $created['json']['id'] ?? 0;
$list = $get('borrows');
check('После POST список содержит новую выдачу', $mode($list) === 'MISS'
    && count(rows($list)) === count(rows($all)) + 1 && rows($list)[0]['id'] === $id);
$path = "borrows/$id";
check('Карточка выдачи даёт MISS, затем HIT', $mode($get($path)) === 'MISS' && $mode($get($path)) === 'HIT');
call('PATCH', "/api/$path", ['status' => 'returned'], $admin);
$item = $get($path);
check('После PATCH карточка содержит новое состояние', $mode($item) === 'MISS' && $item['json']['status'] === 'returned');
check('После PATCH обновился список', $mode($get('borrows')) === 'MISS');
call('PATCH', '/api/books/2', ['title' => 'Новое название'], $admin);
$item = $get($path);
check('Изменение книги обновляет каталог и карточку', $mode($get('books')) === 'MISS'
    && $mode($item) === 'MISS' && $item['json']['book_title'] === 'Новое название');
$get('readers');
call('PATCH', '/api/readers/2', ['name' => 'Новый читатель'], $admin);
check('Изменение имени обновляет читателей и карточку', $mode($get('readers')) === 'MISS'
    && $get($path)['json']['reader_name'] === 'Новый читатель');
$get('borrows');
call('DELETE', "/api/$path", null, $admin);
check('После DELETE карточка недоступна', $get($path)['status'] === 404);
$list = $get('borrows');
check('После DELETE выдачи нет в списке', $mode($list) === 'MISS' && !in_array($id, array_column(rows($list), 'id')));

function runWorker(): string
{
    global $root;
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/worker.php') . ' --until-empty';
    $env = array_merge(getenv(), ['NOTIFY_SECONDS' => '0', 'REPORT_SECONDS' => '0', 'QUEUE_BACKOFF' => '0']);
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
    $log = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    return $log;
}

section('6. Очередь уведомлений');
Queue::flush();
$path = '/api/borrows/1';
$edit = call('PATCH', $path, ['status' => 'issued'], $user);
check('Прежнее состояние не создаёт задачу', $edit['status'] === 200 && Queue::stats()['waiting'] === 0);
$r = call('PATCH', $path, ['status' => 'returned'], $user);
$jobId = $r['headers']['x-job-id'] ?? '';
check('Смена состояния вернула номер задачи', $jobId !== '' && Queue::stats()['waiting'] === 1);
check('До запуска воркера уведомлений нет', $get('notifications')['json'] === []);
[$job, $raw] = Queue::reserve();
check('Задача в обработке', $job['id'] === $jobId && Queue::stats()['processing'] === 1);
App\Jobs\Jobs::run($job);
// Завершение между записью в PostgreSQL и подтверждением. Второй запуск повторит задачу.
runWorker();
$notes = rows($get('notifications'));
check('Повтор после сбоя оставил одно уведомление', count($notes) === 1 && Queue::stats()['processing'] === 0);
check('В сообщении есть книга и переход состояния', str_contains($notes[0]['message'], 'Война и мир')
    && str_contains($notes[0]['message'], 'На руках → Возвращена'));
check('Библиотекарь не видит сообщения администратора', call('GET', '/api/notifications', null, $user)['json'] === []);
expectStatus('Уведомления без входа', 401, call('GET', '/api/notifications'));

section('7. Воркер: ошибки, повторы и восстановление после сбоя (шаг 3)');
// ---------------------------------------------------------------------
Queue::flush();
Queue::push('no_such_type', ['x' => 1]);                   // задача неизвестного типа: воркер не сможет её выполнить
$log = runWorker();
$s = Queue::stats();
check('неудачная задача после всех попыток ушла в «мёртвую» очередь', $s['dead'] === 1 && $s['waiting'] === 0 && $s['processing'] === 0 && $s['delayed'] === 0, json_encode($s));
$dead = Queue::dead()[0] ?? [];
check('в «мёртвой» задаче записаны число попыток (3) и текст ошибки', ($dead['attempts'] ?? 0) === 3 && str_contains($dead['error'] ?? '', 'Неизвестный тип'), json_encode($dead, JSON_UNESCAPED_UNICODE));
check('воркер не остановился из-за ошибки и записал повторы в журнал', substr_count($log, 'повтор позже') === 2 && str_contains($log, 'воркер остановлен'));

Queue::flush();
Queue::push('demo', ['seconds' => 0, 'succeed_on' => 3]);   // «нестабильная» задача: получается только с третьей попытки
$log = runWorker();
$s = Queue::stats();
check('нестабильная задача выполнилась с третьей попытки (в мёртвую очередь не попала)',
    substr_count($log, 'готово за') === 1 && $s['dead'] === 0 && $s['waiting'] === 0 && $s['delayed'] === 0 && $s['processing'] === 0, json_encode($s));

Queue::flush();
Queue::push('demo', ['seconds' => 0]);
Queue::reserve('default', 1);                              // «воркер взял задачу и умер»: она остаётся в списке «в работе»
$s = Queue::stats();
check('после «падения воркера» задача осталась в списке «в работе»', $s['processing'] === 1 && $s['waiting'] === 0, json_encode($s));
$log = runWorker();
$s = Queue::stats();
check('новый воркер вернул её в очередь и выполнил', str_contains($log, 'возвращено в очередь') && str_contains($log, 'готово за') && $s['processing'] === 0 && $s['waiting'] === 0 && $s['dead'] === 0, json_encode($s));

section('8. Отчёт по выдачам');
expectStatus('Заказ без входа', 401, call('POST', '/api/reports', []));
$r = call('POST', '/api/reports', [], $admin);
$url = '/api/reports/' . $r['json']['id'];
check('Заявка принята, адрес и номер задачи получены', $r['status'] === 202
    && $r['headers']['location'] === $url && isset($r['headers']['x-job-id']));
check('Заявка ожидает обработки', call('GET', $url, null, $admin)['json']['status'] === 'queued');
expectStatus('Файл ещё не готов', 409, call('GET', "$url/download", null, $admin));
expectStatus('Чужая заявка', 403, call('GET', $url, null, $user));
expectStatus('Заявка без входа', 401, call('GET', $url));
expectStatus('Несуществующая заявка', 404, $get('reports/9999'));
[$job, $raw] = Queue::reserve();
App\Jobs\Jobs::run($job);
$first = call('GET', $url, null, $admin)['json'];
runWorker();
$ready = call('GET', $url, null, $admin)['json'];
check('Отчёт готов, семь выдач', $ready['status'] === 'done' && $ready['rows_count'] === 7);
check('Повтор сохранил файл и время готовности', $ready === $first);
expectStatus('Чужой файл', 403, call('GET', "$url/download", null, $user));
expectStatus('Файл без входа', 401, call('GET', "$url/download"));
$file = call('GET', "$url/download", null, $admin);
check('CSV содержит заголовок и семь строк', $file['status'] === 200
    && str_contains($file['headers']['content-type'], 'text/csv')
    && substr_count($file['body'], "\n") === 8 && str_contains($file['body'], 'Война и мир'));
$r = call('POST', '/api/reports', [], $user);
runWorker();
$url = $r['headers']['location'];
expectStatus('Библиотекарь скачивает свой файл', 200, call('GET', "$url/download", null, $user));
expectStatus('Администратор видит заявку библиотекаря', 200, call('GET', $url, null, $admin));
check('Очередь разобрана', array_sum(Queue::stats()) === 0);

section('9. Завершение сессии');
expectStatus('Выход', 204, call('POST', '/api/auth/logout', null, $user));
expectStatus('Отозванный токен', 401, call('GET', '/api/borrows', null, $user));
$db->exec("UPDATE auth_tokens SET expires_at = now() - interval '1 hour'");
expectStatus('Истёкший токен', 401, call('GET', '/api/borrows', null, $admin));

Queue::flush();
foreach (glob("$root/storage/reports/report-*.csv") as $file) {
    unlink($file);
}
foreach (['schema', 'seed'] as $script) {
    $db->exec(file_get_contents("$root/sql/$script.sql"));
}
App\Core\Cache::flushApp();
echo "\nИтого: $passed прошло, $failed не прошло\n";
exit($failed === 0 ? 0 : 1);
