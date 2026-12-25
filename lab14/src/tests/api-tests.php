<?php
// tests/api-tests.php — автоматические тесты API (комплексная проверка серверной части).
//
// Запуск (сервер должен быть запущен: php -S 127.0.0.1:8014 -t public):
//     php tests/api-tests.php
//     php tests/api-tests.php http://127.0.0.1:8014     # другой адрес сервера
//
// Тест — это запрос и проверка ответа. Каждая проверка печатает PASS (прошла) или FAIL (не прошла) и пояснение.
// В начале база данных возвращается к исходному состоянию (bin/reset-db.php), поэтому тесты можно запускать сколько угодно раз.
// Код завершения 0 — все проверки прошли, 1 — есть ошибки (удобно для автоматического запуска).

declare(strict_types=1);

use App\Core\Queue;
use App\Core\ClickHouse;
use App\Core\Search;

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8014', '/');
$root = dirname(__DIR__);

// ---------------------------------------------------------------------
// Инструменты теста (ГОТОВО)
// ---------------------------------------------------------------------

// Отправляет запрос. Возвращает ['status' => 200, 'headers' => [...], 'json' => [...], 'body' => '...'].
function call(string $method, string $path, ?array $body = null, ?string $token = null, ?string $rawBody = null, bool $bypass = false, bool $postgres = false): array
{
    global $base;
    $headers = ['Accept: application/json'];
    if ($postgres) {
        $headers[] = 'X-Search-Mode: postgres';
    }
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
        fwrite(STDERR, "Не удалось подключиться к $base. Запущен ли сервер (php -S 127.0.0.1:8014 -t public)?\n");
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

function queued(string $type): int
{
    $count = 0;
    foreach (App\Core\Queue::redis()->lRange('queue:default', 0, -1) as $raw) {
        if ((json_decode($raw, true)['type'] ?? '') === $type) {
            $count++;
        }
    }
    return $count;
}

function runWorker(array $extraEnv = []): string
{
    global $root;
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/worker.php') . ' --until-empty';
    $env = array_merge(getenv(), ['NOTIFY_SECONDS' => '0', 'REPORT_SECONDS' => '0', 'QUEUE_BACKOFF' => '0'], $extraEnv);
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
check('Прежнее состояние не создаёт задачу', $edit['status'] === 200 && queued('notification') === 0);
Queue::flush();
$r = call('PATCH', $path, ['status' => 'returned'], $user);
$jobId = $r['headers']['x-job-id'] ?? '';
check('Смена состояния вернула номер задачи', $jobId !== '' && queued('notification') === 1);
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

section('10. Журнал событий: запись (шаги 1–2)');
// ---------------------------------------------------------------------
$db = App\Core\Database::connection();
$countEvents = fn(string $type): int => (int) $db->query("SELECT COUNT(*) FROM events WHERE type = " . $db->quote($type))->fetchColumn();
$lastEvent = fn(string $type): array => $db->query("SELECT *, details::text AS details_text FROM events WHERE type = " . $db->quote($type) . " ORDER BY id DESC LIMIT 1")->fetch() ?: [];
$userId = fn(string $email): int => (int) $db->query("SELECT id FROM users WHERE email = " . $db->quote($email))->fetchColumn();

$secret = 'Секрет-для-проверки-журнала-777';
$before = $countEvents('login_failed');
$r = call('POST', '/api/auth/login', ['email' => 'alexey@example.com', 'password' => $secret]);
expectStatus('вход с неверным паролем', 401, $r);
$e = $lastEvent('login_failed');
check('неудачный вход записан в журнал (login_failed)', $countEvents('login_failed') === $before + 1, 'событий было ' . $before . ', стало ' . $countEvents('login_failed'));
check('в событии есть email и причина, а пароля нет нигде в записи', str_contains($e['details_text'] ?? '', 'alexey@example.com') && str_contains($e['details_text'] ?? '', 'wrong_password') && !str_contains(json_encode($e, JSON_UNESCAPED_UNICODE), $secret));
check('номер запроса в событии совпадает с заголовком ответа X-Request-Id', ($e['request_id'] ?? '') !== '' && ($e['request_id'] ?? '') === ($r['headers']['x-request-id'] ?? 'нет'), 'в событии «' . ($e['request_id'] ?? '') . '», в заголовке «' . ($r['headers']['x-request-id'] ?? '') . '»');
check('участник известен (Алексей) — user_id заполнен, категория auth', (int) ($e['user_id'] ?? 0) === $userId('alexey@example.com') && ($e['category'] ?? '') === 'auth');
call('POST', '/api/auth/login', ['email' => 'nobody@example.com', 'password' => $secret]);
$e = $lastEvent('login_failed');
check('неизвестный email: событие записано, user_id пустой', str_contains($e['details_text'] ?? '', 'unknown_email') && $e['user_id'] === null);

$before = $countEvents('login');
$r = call('POST', '/api/auth/login', ['email' => 'alexey@example.com', 'password' => '123456']);
$alex = $r['json']['token'] ?? '';
$e = $lastEvent('login');
check('успешный вход записан (login), user_id — Алексей', $countEvents('login') === $before + 1 && (int) ($e['user_id'] ?? 0) === $userId('alexey@example.com'));
check('в событии входа нет токена и хеша пароля', $alex !== '' && !str_contains(json_encode($e, JSON_UNESCAPED_UNICODE), $alex) && !str_contains(json_encode($e), '$2y$'));
$before = $countEvents('logout');
expectStatus('выход', 204, call('POST', '/api/auth/logout', null, $alex));
$e = $lastEvent('logout');
check('выход записан (logout), user_id — Алексей', $countEvents('logout') === $before + 1 && (int) ($e['user_id'] ?? 0) === $userId('alexey@example.com'));

$admin = login('vika@example.com');
$adminId = $userId('vika@example.com');
foreach ([
    'borrow' => [['book_id' => 1, 'reader_id' => 2, 'due_date' => '2027-01-20'], ['status' => 'returned']],
    'reader' => [['name' => 'Тестовый читатель', 'card_number' => '099'], ['name' => 'Читатель']],
    'book' => [['title' => 'Метель', 'author' => 'Александр Пушкин', 'genre' => 'Повесть', 'year' => 1831], ['year' => 1832]],
] as $entity => [$fields, $changes]) {
    $url = '/api/' . $entity . 's';
    $r = call('POST', $url, $fields, $admin);
    $id = $r['json']['id'];
    $e = $lastEvent($entity . '_created');
    check("$entity: создание, автор и номер запроса", $r['status'] === 201 && $e['entity_type'] === $entity
        && $e['entity_id'] === $id && $e['user_id'] === $adminId && $r['headers']['x-request-id'] === $e['request_id']);
    $url .= '/' . $id;
    $r = call('PATCH', $url, $changes, $admin);
    $e = $lastEvent($entity . '_updated');
    $details = json_decode($e['details_text'], true);
    check("$entity: изменённые поля", $r['status'] === 200 && $e['entity_id'] === $id && $details['changed'] === array_keys($changes));
    if ($entity === 'borrow') {
        check('Переход состояния выдачи', $details['status'] === ['issued', 'returned']);
    }
    $r = call('DELETE', $url, null, $admin);
    $e = $lastEvent($entity . '_deleted');
    check("$entity: удаление", $r['status'] === 204 && $e['entity_id'] === $id);
    $failedDelete = $countEvents($entity . '_deleted');
    check("$entity: после 404 нет повторной записи", call('DELETE', $url, null, $admin)['status'] === 404
        && $countEvents($entity . '_deleted') === $failedDelete);
}

$before = $countEvents('server_error');
$r = call('GET', '/api/debug/error', null, $admin);
expectStatus('учебная ошибка сервера', 500, $r);
$e = $lastEvent('server_error');
check('ошибка записана (server_error): категория system, участник — тот, кто делал запрос (Вика), в details путь запроса', $countEvents('server_error') === $before + 1 && ($e['category'] ?? '') === 'system' && (int) ($e['user_id'] ?? 0) === $adminId && str_contains($e['details_text'] ?? '', '/api/debug/error'));
check('у ответа 500 тоже есть X-Request-Id, и он совпадает с событием', ($r['headers']['x-request-id'] ?? '') === ($e['request_id'] ?? 'нет'));

$total = (int) $db->query('SELECT COUNT(*) FROM events')->fetchColumn();
$devNull = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$oldLog = ini_set('error_log', $devNull);                     // сообщение об ошибке записи в этой проверке ожидаемо: в вывод тестов его не пускаем
App\Core\Events::log('no_such_type', 'неизвестный тип');
ini_set('error_log', (string) $oldLog);
check('неизвестный тип события не записывается и не роняет приложение', (int) $db->query('SELECT COUNT(*) FROM events')->fetchColumn() === $total);
App\Core\Events::log('login', 'Проверка очистки секретов', ['user_id' => null, 'details' => ['password' => 'пароль-П1', 'a' => ['TOKEN' => 'токен-Т1', 'b' => 2]]]);
$e = $lastEvent('login');
check('секретные ключи (password, token, в том числе вложенные и в любом регистре) в журнал не попадают', ($e['description'] ?? '') === 'Проверка очистки секретов' && !str_contains($e['details_text'], 'пароль-П1') && !str_contains($e['details_text'], 'токен-Т1') && str_contains($e['details_text'], '"b": 2'), $e['details_text'] ?? '');
$wrong = $db->query("SELECT type, category FROM events GROUP BY type, category")->fetchAll();
$bad = array_filter($wrong, fn($row) => (App\Core\Events::TYPES[$row['type']] ?? null) !== $row['category']);
check('у каждого типа события правильная категория', $wrong !== [] && $bad === []);

// ---------------------------------------------------------------------
section('11. Журнал событий: просмотр через API (шаг 3)');
// ---------------------------------------------------------------------
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/seed-events.php') . ' --count=3000 --days=30 --clear > ' . $devNull);
$admin = login('vika@example.com');
$user = login('alexey@example.com');
$day = fn(string $sql): string => (string) $db->query("SELECT ($sql)::text")->fetchColumn();   // даты берём у самой базы: так совпадают границы дней
$ev = fn(string $query, ?string $token = null): array => call('GET', '/api/events' . $query, null, $token ?? $admin);

expectStatus('GET /api/events без токена', 401, call('GET', '/api/events'));
expectStatus('GET /api/events под библиотекарем (журнал только для администратора)', 403, call('GET', '/api/events', null, $user));
$r = $ev('?limit=5');
expectStatus('GET /api/events под администратором', 200, $r);
check('limit=5 вернул пять записей', count(rows($r)) === 5, 'получено ' . count(rows($r)));
check('в заголовке X-Total-Count — общее число событий в журнале', (int) ($r['headers']['x-total-count'] ?? -1) === (int) $db->query('SELECT COUNT(*) FROM events')->fetchColumn());
$times = array_column(rows($r), 'occurred_at');
$sorted = $times; rsort($sorted);
check('по умолчанию новые события сверху', $times === $sorted && count($times) === 5);
$asc = array_column(rows($ev('?limit=5&sort=time')), 'occurred_at');
$ascSorted = $asc; sort($ascSorted);
check('sort=time: старые сверху', $asc !== [] && $asc === $ascSorted && $asc[0] < ($times[0] ?? ''));
check('у события есть имя участника, категория и details в виде объекта', isset(rows($r)[0]['user_name'], rows($r)[0]['category']) && is_array(rows($r)[0]['details']) && !str_contains($r['body'], 'password_hash'));

$r = $ev('?type=login&limit=500');
$dbCount = (int) $db->query("SELECT COUNT(*) FROM events WHERE type = 'login'")->fetchColumn();
check('фильтр type=login: только входы, общее число совпадает с базой', rows($r) !== [] && count(array_filter(rows($r), fn($x) => $x['type'] !== 'login')) === 0 && (int) $r['headers']['x-total-count'] === $dbCount, 'в базе ' . $dbCount . ', в заголовке ' . ($r['headers']['x-total-count'] ?? '?'));
$alexId = $userId('alexey@example.com');
$r = $ev("?user_id=$alexId&limit=500");
$dbCount = (int) $db->query("SELECT COUNT(*) FROM events WHERE user_id = $alexId")->fetchColumn();
check('фильтр user_id: только события этого участника, число совпадает с базой', rows($r) !== [] && count(array_filter(rows($r), fn($x) => $x['user_id'] !== $alexId)) === 0 && (int) $r['headers']['x-total-count'] === $dbCount);
$from = $day('current_date - 5');
$to = $day('current_date - 3');
$r = $ev("?from=$from&to=$to&limit=500");
$dbCount = (int) $db->query("SELECT COUNT(*) FROM events WHERE occurred_at >= '$from'::date AND occurred_at < '$to'::date + 1")->fetchColumn();
$inside = array_filter(rows($r), fn($x) => substr($x['occurred_at'], 0, 10) >= $from && substr($x['occurred_at'], 0, 10) <= $to);
check('фильтр по периоду from–to (обе даты включительно)', rows($r) !== [] && count($inside) === count(rows($r)) && (int) $r['headers']['x-total-count'] === $dbCount, "в базе $dbCount, в заголовке " . ($r['headers']['x-total-count'] ?? '?'));
$r = $ev("?type=borrow_updated&user_id=$alexId&from=$from");
$dbCount = (int) $db->query("SELECT COUNT(*) FROM events WHERE type = 'borrow_updated' AND user_id = $alexId AND occurred_at >= '$from'::date")->fetchColumn();
check('фильтры можно сочетать', (int) $r['headers']['x-total-count'] === $dbCount && $dbCount > 0);
$r = $ev('?type=login&user_id=999999');
check('нет подходящих событий: пустой список и X-Total-Count: 0 (не ошибка)', $r['status'] === 200 && rows($r) === [] && ($r['headers']['x-total-count'] ?? '') === '0');

$all = array_column(rows($ev('?limit=20')), 'id');
$page = array_column(rows($ev('?limit=10&offset=10')), 'id');
check('постраничный вывод: limit=10&offset=10 — это записи 11–20 общего списка', count($page) === 10 && $page === array_slice($all, 10, 10));
check('limit больше 500 урезается до 500', count(rows($ev('?limit=100000'))) === 500);

$r = $ev('?type=wrong');
check('неизвестный тип события: 422 и ошибка в поле type', $r['status'] === 422 && isset($r['json']['errors']['type']));
$r = $ev('?from=2026-13-45');
check('несуществующая дата: 422 и ошибка в поле from', $r['status'] === 422 && isset($r['json']['errors']['from']));
check('неверная сортировка: 422', $ev('?sort=id')['status'] === 422);
check('номер участника не число: 422', $ev('?user_id=abc')['status'] === 422);
$r = $ev('?type=' . rawurlencode("login' OR '1'='1"));
check('SQL-инъекция в параметре type не срабатывает (422)', $r['status'] === 422);
$r = $ev('?from=' . rawurlencode("2026-01-01'; DROP TABLE events; --"));
check('SQL-инъекция в параметре from не срабатывает, таблица на месте', $r['status'] === 422 && (int) $db->query('SELECT COUNT(*) FROM events')->fetchColumn() > 0);

// ---------------------------------------------------------------------
section('12. Журнал событий: аналитические запросы (шаг 4)');
// ---------------------------------------------------------------------
$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/analytics.php') . ' --json 2>&1');
$analytics = json_decode($out, true);
check('bin/analytics.php --json выполнился и вернул шесть запросов', is_array($analytics) && count($analytics) === 6, substr($out, 0, 120));
$analytics = is_array($analytics) ? $analytics : [];
$q = function (int $n) use ($analytics): ?array {
    foreach ($analytics as $title => $result) {
        if (str_starts_with($title, "$n. ")) {
            return $result;
        }
    }
    return null;
};
$totalEvents = (int) $db->query('SELECT COUNT(*) FROM events')->fetchColumn();
check('запросы 1–4 написаны (не пустые) и выполняются без ошибок', $q(1) !== null && $q(2) !== null && $q(3) !== null && $q(4) !== null);
$byType = $q(1) ?? [];
check('1. по типам: сумма равна числу событий, типы от частых к редким', $byType !== [] && array_sum(array_column($byType, 'total')) === $totalEvents && array_column($byType, 'total') === (function () use ($byType) { $c = array_column($byType, 'total'); rsort($c); return $c; })());
$top = $q(2) ?? [];
$dbTop = $db->query('SELECT u.name, COUNT(*) AS n FROM events e JOIN users u ON u.id = e.user_id GROUP BY u.id, u.name ORDER BY n DESC LIMIT 1')->fetch();
check('2. самые активные: не больше пяти, первым идёт участник с наибольшим числом действий', $top !== [] && count($top) <= 5 && ($top[0]['name'] ?? '') === $dbTop['name'] && (int) $top[0]['actions'] === (int) $dbTop['n'], json_encode($top[0] ?? [], JSON_UNESCAPED_UNICODE));
$days = $q(3) ?? [];
$dbDays = (int) $db->query("SELECT COUNT(*) FROM events WHERE occurred_at >= current_date - 13")->fetchColumn();
$dates = array_column($days, 'day');
$datesSorted = $dates; sort($datesSorted);
check('3. по дням: сумма равна числу событий за 14 дней, даты по возрастанию', $days !== [] && array_sum(array_column($days, 'total')) === $dbDays && $dates === $datesSorted, 'сумма ' . array_sum(array_column($days, 'total')) . ', в базе ' . $dbDays);
$cat = $q(4) ?? [];
$names = array_column($cat, 'category');
sort($names);
check('4. категории: auth, data и system; сумма долей около 100 %', $names === ['auth', 'data', 'system'] && abs(array_sum(array_column($cat, 'percent')) - 100) < 0.5, json_encode($cat));
$err = $q(0) ?? [];
check('0. (пример) доля ошибок по дням — число от 0 до 100', $err !== [] && count(array_filter($err, fn($x) => $x['error_percent'] < 0 || $x['error_percent'] > 100)) === 0);

// ---------------------------------------------------------------------
section('13. Дополнительные проверки журнала');
$before = $countEvents('borrow_created');
$r = call('POST', '/api/borrows', [], $admin);
check('Отклонённая выдача не попала в журнал', $r['status'] === 422 && $before === $countEvents('borrow_created'));
$oldLog = ini_set('error_log', $devNull);
App\Core\Events::log('login', 'Ошибка внешнего ключа', ['user_id' => -1]);
ini_set('error_log', (string) $oldLog);
check('После ошибки INSERT приложение продолжает работу', $lastEvent('login')['description'] !== 'Ошибка внешнего ключа'
    && $ev('?limit=1')['status'] === 200);
check('Обратный порядок дат отклонён', $ev('?from=2026-02-02&to=2026-02-01')['status'] === 422);
check('Отрицательное смещение отклонено', $ev('?offset=-1')['status'] === 422);
check('По часам учтены все события', array_sum(array_column($q(5), 'total')) === $totalEvents);
check('Вложенные токены удалены', App\Core\Events::clean(['a' => [['Access_Token' => 'x', 'id' => 2]]]) === ['a' => [['id' => 2]]]);

section('14. Индекс выдач');
Queue::flush();
foreach (['schema', 'seed'] as $script) {
    $db->exec(file_get_contents("$root/sql/$script.sql"));
}
App\Core\Cache::flushApp();
$admin = login('vika@example.com');
$user = login('alexey@example.com');
check('OpenSearch отвечает', Search::ping());
$alias = Search::alias();
$os = fn($path) => Search::request('GET', "/$alias/$path");
$doc = fn($id) => $os("_doc/$id")['json']['_source'] ?? null;
$first = Search::reindexAll();
$second = Search::reindexAll();
check('После двух загрузок остался один индекс с 7 документами',
    $os('_count')['json']['count'] === 7 && in_array($first['index'], $second['removed'], true)
    && count(Search::request('GET', "/_cat/indices/{$alias}_v*?format=json")['json']) === 1);
$m = array_values($os('_mapping')['json'])[0]['mappings']['properties'];
foreach (['title','author','genre'] as $field) {
    check("Анализатор russian для $field", $m[$field]['analyzer'] === 'russian');
}
check('Фильтры и дата', $m['reader_id']['type'] === 'integer' && $m['status']['type'] === 'keyword' && $m['due_date']['type'] === 'date');
$tokens = Search::request('POST', "/$alias/_analyze", ['analyzer'=>'russian','text'=>'война войной'])['json']['tokens'];
check('Одна основа у двух форм слова', count($tokens) === 2 && $tokens[0]['token'] === $tokens[1]['token']);
try {
    Search::bulk([['id'=>9001,'due_date'=>'нет даты']], $alias);
    check('Ошибка даты в пакете', false);
} catch (RuntimeException $error) {
    check('Ошибка даты в пакете', $error->getCode() === 502 && $doc(9001) === null);
}

section('15. Синхронизация');
$id = call('POST', '/api/borrows', ['book_id'=>2, 'reader_id'=>3, 'due_date'=>date('Y-m-d', strtotime('+7 days'))], $user)['json']['id'];
check('До запуска воркера новой выдачи в поиске нет', queued('search_index') === 1 && !$doc($id));
$log = runWorker();
check('После запуска выдача появилась', str_contains($log, 'search_index: готово') && $doc($id)['title'] === 'Капитанская дочка');
call('PATCH', "/api/borrows/$id", ['reader_id'=>2], $user);
call('PATCH', "/api/borrows/$id", ['reader_id'=>1], $user);
check('В индексе ещё старый читатель', $doc($id)['reader_id'] === 3);
runWorker();
check('При повторе берётся последняя версия без дублей', $doc($id)['reader_id'] === 1 && $os('_count')['json']['count'] === 8);
call('PATCH', '/api/books/2', ['title'=>'Новое название'], $admin);
runWorker();
check('Обновились обе выдачи одной книги', $doc(2)['title'] === 'Новое название' && $doc($id)['title'] === 'Новое название');
call('PATCH', '/api/books/2', ['title'=>'Капитанская дочка'], $admin);
call('DELETE', "/api/borrows/$id", null, $admin);
Queue::push('search_index', ['borrow_id'=>$id]);
runWorker();
check('Повторное удаление безопасно', !$doc($id) && $os('_count')['json']['count'] === 7 && Queue::stats()['dead'] === 0);

section('16. Поиск через API');
$find = fn($q, $extra='', $pg=false) => call('GET', '/api/search?q='.rawurlencode($q).$extra, null, $user, null, false, $pg);
$ids = fn($r) => array_column($r['json']['results'], 'id');
expectStatus('Без авторизации', 401, call('GET', '/api/search?q=test'));
expectStatus('Пустой запрос', 422, $find('  '));
expectStatus('Неверное состояние', 422, $find('война','&status=bad'));
$r = $find('войной');
check('Словоформа и подсветка', $ids($r) === [1] && str_contains($r['json']['results'][0]['highlight']['title'], '<mark>Война</mark>'));
check('Заголовки, оценка и время', $r['headers']['x-search-engine'] === 'opensearch' && (int)$r['headers']['x-total-count'] === 1
    && $r['json']['results'][0]['score'] > 0 && isset($r['json']['took_ms']));
check('Опечатка', $ids($find('Дубровскиий')) === [6]);
check('Слова в другом порядке', $ids($find('наказание преступление')) === [4]);
check('Поиск по жанру', $ids($find('стихах')) === [5]);
check('Автор и два фильтра', $ids($find('Пушкин','&reader_id=1&status=returned')) === [6]);
$r = $find('Пушкин','&status=issued');
check('Нет совпадений', $r['status'] === 200 && $r['json']['total'] === 0 && $ids($r) === [] && !empty($r['json']['message']));
$a = $find('Пушкин','&limit=2');
$b = $find('Пушкин','&limit=2&offset=2');
check('Страницы не пересекаются', $a['json']['total'] === 3 && $b['json']['total'] === 3 && count(array_unique(array_merge($ids($a), $ids($b)))) === 3 && count($ids($a)) === 2);
$entry = call('GET','/api/events?type=search&limit=1',null,$admin)['json'][0];
check('Журнал содержит запрос, время, источник и число совпадений', $entry['request_id'] === $b['headers']['x-request-id']
    && $entry['details']['q'] === 'Пушкин' && $entry['details']['found'] === 3 && isset($entry['details']['took_ms']) && $entry['details']['engine'] === 'opensearch');
$r = $find('Дубровский','',true);
check('Запасной режим', $r['headers']['x-search-engine'] === 'postgres' && $ids($r) === [6] && !$ids($find('войной','',true)));
call('PATCH','/api/books/1',['title'=>'Маяк'], $admin);
call('PATCH','/api/books/2',['genre'=>'Маяк'], $admin);
call('PATCH','/api/books/3',['title'=>'<b>Остров</b>'], $admin);
runWorker();
$hits = $find('Маяк')['json']['results'];
check('Название важнее жанра', array_column($hits,'id') === [1,2] && $hits[0]['score'] > $hits[1]['score']);
$html = $find('остров')['json']['results'][0]['highlight']['title'] ?? '';
check('Теги книги экранированы', str_contains($html,'&lt;b&gt;') && str_contains($html,'<mark>') && !str_contains($html,'<b>'), $html);

section('17. Дополнительные сценарии библиотеки');
check('Другой читатель не попадает в запасную выдачу', $ids($find('Дубровский','&reader_id=2',true)) === []);
expectStatus('Ошибочный номер читателя', 422, $find('Пушкин','&reader_id=x'));
check('После смены жанра старая запись исчезла', !$ids($find('историческая')) && $ids($find('маяк','&reader_id=2')) === [2]);

section('18. Подключение к ClickHouse и таблица (шаги 1–2)');
// ---------------------------------------------------------------------
$chUrl = config('clickhouse')['url'];
// Достижим ли ClickHouse по сети: проверяем сами, не через ваш код, чтобы отличить «не запущен» от «задания ещё не выполнены»
$chReachable = trim((string) @file_get_contents($chUrl . '/ping', false, stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]))) === 'Ok.';
check('ClickHouse запущен и отвечает по сети (' . $chUrl . ')', $chReachable,
    'нет связи: выполните docker compose up -d clickhouse, подождите несколько секунд и проверьте CLICKHOUSE_PORT; разделы 18–22 пропущены');
// Безопасные обёртки (ГОТОВО): пока методы ClickHouse ещё не написаны, они не роняют тест исключением, а дают пустой результат,
// и проверка просто не проходит.
$chq = function (string $sql, array $params = []): array {
    try {
        return ClickHouse::query($sql, $params);
    } catch (Throwable $e) {
        return [];
    }
};
$chx = function (string $sql): bool {
    try {
        ClickHouse::execute($sql);
        return true;
    } catch (Throwable $e) {
        return false;
    }
};
$exportAll = function (): int {
    try {
        return App\Jobs\EventsExportJob::exportAll();
    } catch (Throwable $e) {
        return -1;
    }
};
if ($chReachable) {
    check('ClickHouse::ping() видит ClickHouse (задание 1.1)', ClickHouse::ping(), 'метод вернул false: проверьте ClickHouse::request() (адрес, заголовки X-ClickHouse-User и X-ClickHouse-Key)');
    $two = null;
    try {
        $two = ClickHouse::query('SELECT 1 + 1 AS two')[0]['two'] ?? null;
    } catch (Throwable $e) {
    }
    check('ClickHouse::query() возвращает строки как массивы, а числа как числа (задание 1.2)', $two === 2, 'получено ' . var_export($two, true));
    $param = null;
    try {
        $param = ClickHouse::query('SELECT {x:UInt32} + 1 AS r', ['x' => 41])[0]['r'] ?? null;
    } catch (Throwable $e) {
    }
    check('значения параметров запроса подставляет ClickHouse (param_x в адресе), а не склейка строк', $param === 42, 'получено ' . var_export($param, true));
    $thrown = null;
    try {
        ClickHouse::query('SELECT * FROM table_which_does_not_exist');
    } catch (Throwable $e) {
        $thrown = $e;
    }
    check('запрос к несуществующей таблице даёт исключение с текстом ошибки ClickHouse (не 503)', $thrown !== null && $thrown->getCode() !== 503 && str_contains($thrown->getMessage(), 'table_which_does_not_exist'),
        $thrown === null ? 'исключения нет: код ответа проверяется? (задание 1.1)' : $thrown->getMessage());

    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/clickhouse-init.php') . ' --recreate > ' . $devNull, $initCode);
    check('php bin/clickhouse-init.php --recreate создаёт базу и таблицу events', $initCode === 0);
    $t = $chq("SELECT engine, partition_key, sorting_key FROM system.tables WHERE database = {db:String} AND name = 'events'", ['db' => config('clickhouse')['database']])[0] ?? [];
    check('таблица events: движок MergeTree (задание 2.1)', ($t['engine'] ?? '') === 'MergeTree', 'сейчас движок «' . ($t['engine'] ?? 'таблицы нет') . '»');
    check('таблица events: разделы по месяцам toYYYYMM(occurred_at)', str_contains(str_replace(' ', '', $t['partition_key'] ?? ''), 'toYYYYMM(occurred_at)'), 'ключ раздела: «' . ($t['partition_key'] ?? '') . '»');
    check('таблица events: порядок хранения начинается с дня и типа события', str_starts_with(str_replace(' ', '', $t['sorting_key'] ?? ''), 'toDate(occurred_at),type'), 'порядок: «' . ($t['sorting_key'] ?? '') . '»');
    $type = $chq("SELECT type FROM system.columns WHERE database = {db:String} AND table = 'events' AND name = 'type'", ['db' => config('clickhouse')['database']])[0]['type'] ?? '';
    check('столбец type хранится как LowCardinality(String) (словарь значений: меньше места, быстрее)', $type === 'LowCardinality(String)', 'тип: ' . $type);

    $n = 0;
    $back = [];
    try {
        ClickHouse::execute('DROP TABLE IF EXISTS test_tmp');
        ClickHouse::execute('CREATE TABLE test_tmp (id UInt32, name String, at DateTime64(3, \'UTC\')) ENGINE = Memory');
        $n = ClickHouse::insert('test_tmp', [['id' => 1, 'name' => 'Привет, «мир»', 'at' => '2026-01-02 03:04:05.678'], ['id' => 2, 'name' => "Кавычка \" и перенос\nстроки", 'at' => '2026-01-02 03:04:06.000']]);
        $back = ClickHouse::query('SELECT id, name, toString(at) AS at FROM test_tmp ORDER BY id');
    } catch (Throwable $e) {
    }
    $chx('DROP TABLE IF EXISTS test_tmp');
    check('insert() вставляет пачку: русский текст, кавычки и переводы строк возвращаются без искажений (задание 2.2)',
        $n === 2 && count($back) === 2 && ($back[0]['name'] ?? '') === 'Привет, «мир»' && ($back[1]['name'] ?? '') === "Кавычка \" и перенос\nстроки" && ($back[0]['at'] ?? '') === '2026-01-02 03:04:05.678',
        json_encode($back, JSON_UNESCAPED_UNICODE));
    check('insert() пустого массива ничего не делает и возвращает 0', ClickHouse::insert('events', []) === 0);

    // ---------------------------------------------------------------------
    section('19. Выгрузка событий из PostgreSQL в ClickHouse (шаг 3)');
    // ---------------------------------------------------------------------
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/reset-db.php') . ' > ' . $devNull);   // чистая база, пустой ClickHouse и очередь
    $admin = login('vika@example.com');
    $user = login('alexey@example.com');
    Queue::flush();
    Queue::redis()->del('export:scheduled', 'export:lock');          // Queue::flush() чистит только списки очереди: ключи выгрузки удаляем сами
    $db = App\Core\Database::connection();
    $pgCount = fn(): int => (int) $db->query('SELECT COUNT(*) FROM events')->fetchColumn();
    $chCount = fn(): int => (int) ($chq('SELECT count() AS n FROM events')[0]['n'] ?? -1);

    call('POST', '/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'неверный']);       // неудачный вход: участник неизвестен
    $created = call('POST', '/api/borrows', ['book_id' => 1, 'reader_id' => 2, 'due_date' => date('Y-m-d', strtotime('+7 days'))], $admin);
    $borrowId = $created['json']['id'] ?? 0;
    call('PATCH', "/api/borrows/$borrowId", ['reader_id' => 3], $admin);
    call('PATCH', "/api/borrows/$borrowId", ['status' => 'returned'], $user);
    check('после нескольких событий ждёт ровно одна задача events_export (задачи склеиваются, задание 3.2)', queued('events_export') === 1, 'в очереди events_export: ' . queued('events_export'));
    check('ключ export:scheduled в Redis существует и скоро исчезнет сам (TTL не больше 60 с)', ($t = Queue::redis()->ttl('export:scheduled')) > 0 && $t <= 60, 'ttl = ' . var_export($t ?? null, true));
    check('до воркера в ClickHouse ещё ничего нет: выгружает воркер, а не запрос', $chCount() === 0, 'в ClickHouse ' . $chCount());

    $log = runWorker();
    check('после воркера в ClickHouse столько же событий, сколько в PostgreSQL (задание 3.1)', $pgCount() > 0 && $chCount() === $pgCount(), 'PostgreSQL ' . $pgCount() . ', ClickHouse ' . $chCount());
    check('задача выгрузки выполнена: очередь пуста, «мёртвых» нет, ключ export:scheduled удалён', Queue::stats()['waiting'] === 0 && Queue::stats()['dead'] === 0 && Queue::redis()->exists('export:scheduled') === 0,
        json_encode(Queue::stats()));

    $row = $chq("SELECT user_id, user_name, user_role, category, entity_type, entity_id FROM events WHERE type = 'borrow_created' ORDER BY id DESC LIMIT 1")[0] ?? [];
    check('событие borrow_created в ClickHouse: участник Вика (admin), объект borrow, номер созданной выдачи',
        ($row['user_name'] ?? '') === 'Вика' && ($row['user_role'] ?? '') === 'admin' && ($row['entity_type'] ?? '') === 'borrow' && ($row['entity_id'] ?? 0) === $borrowId && ($row['category'] ?? '') === 'data',
        json_encode($row, JSON_UNESCAPED_UNICODE));
    $anon = $chq("SELECT user_id, user_name, JSONExtractString(details, 'email') AS email FROM events WHERE type = 'login_failed' ORDER BY id DESC LIMIT 1")[0] ?? [];
    check('неудачный вход без участника: user_id = 0, имя пустое, а дополнительные данные (JSON) сохранились', ($anon['user_id'] ?? -1) === 0 && ($anon['user_name'] ?? 'x') === '' && ($anon['email'] ?? '') === 'nobody@example.com',
        json_encode($anon, JSON_UNESCAPED_UNICODE));
    $age = (int) ($chq('SELECT dateDiff(\'second\', max(occurred_at), now()) AS d FROM events')[0]['d'] ?? 99999);
    check('время событий перенесено верно (UTC): последнее событие было не больше двух минут назад', $age >= -5 && $age < 120, "разница $age с: проверьте перевод времени в UTC в запросе");

    check('повторный перенос ничего не делает: exportAll() вернул 0, дублей нет (отметка прогресса — max(id) в ClickHouse)',
        $exportAll() === 0 && $chCount() === $pgCount() && $chCount() > 0);

    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/seed-events.php') . ' --count=12000 --days=30 --clear > ' . $devNull);   // сразу в PostgreSQL, минуя Events::log
    $before = $chCount();
    $moved = $exportAll();
    check('большой журнал переносится несколькими пачками (по export_batch событий) и полностью', $moved === 12000 && $chCount() === $before + 12000 && $chCount() === $pgCount(), "перенесено $moved; PostgreSQL " . $pgCount() . ', ClickHouse ' . $chCount());
    $dups = (int) ($chq('SELECT count() - uniqExact(id) AS d FROM events')[0]['d'] ?? -1);
    check('в ClickHouse нет повторяющихся номеров событий', $dups === 0, "повторов: $dups");

    Queue::redis()->set('export:lock', 'другой воркер', ['ex' => 60]);
    $locked = false;
    try {
        (new App\Jobs\EventsExportJob())->handle([], 'testjob00000002', 1);
    } catch (RuntimeException $e) {
        $locked = true;
    }
    Queue::redis()->del('export:lock');
    check('пока блокировка занята другим воркером, задача выгрузки не работает, а просит повторить позже', $locked);

    Queue::flush();
    Queue::redis()->del('export:scheduled', 'export:lock');
    $pending = $pgCount();
    call('POST', '/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'неверный']);
    $log = runWorker(['CLICKHOUSE_PORT' => '1']);                // воркер, который не видит ClickHouse (порт 1)
    check('если ClickHouse недоступен, задача не падает и не уходит в «мёртвую» очередь: события дозагрузятся позже',
        Queue::stats()['dead'] === 0 && Queue::stats()['waiting'] === 0 && str_contains($log, 'отложена'), json_encode(Queue::stats()) . ' ' . substr($log, -160));

    // ---------------------------------------------------------------------
    check('При сбое новое событие осталось в PostgreSQL', $pgCount() === $pending + 1 && $chCount() === $pending);
    call('POST', '/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'неверный']);
    runWorker();
    check('После восстановления перенесены оба события без повторов', $chCount() === $pending + 2 && $exportAll() === 0);

    section('20. Аналитические запросы в ClickHouse (шаг 4)');
    // ---------------------------------------------------------------------
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/reset-db.php') . ' > ' . $devNull);
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/seed-events.php') . ' --count=6000 --days=30 --clear > ' . $devNull);
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/seed-search-events.php') . ' --count=800 --days=30 > ' . $devNull);
    $exportAll();
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/analytics-ch.php') . ' --json 2>&1');
    $ch = json_decode($out, true);
    check('bin/analytics-ch.php --json выполнился и вернул семь запросов (0–6)', is_array($ch) && count($ch) === 7, substr($out, 0, 160));
    $ch = is_array($ch) ? $ch : [];
    $qq = function (int $n) use ($ch): ?array {
        foreach ($ch as $title => $result) {
            if (str_starts_with($title, "$n. ")) {
                return $result;
            }
        }
        return null;
    };
    check('запросы 1–5 написаны (не заглушки) и выполняются без ошибок', $qq(1) !== null && $qq(2) !== null && $qq(3) !== null && $qq(4) !== null && $qq(5) !== null,
        'не написаны: ' . implode(', ', array_filter([1, 2, 3, 4, 5], fn($n) => $qq($n) === null)));
    $pg = fn(string $sql): array => $db->query($sql)->fetchAll();
    $total = $pgCount();

    $byType = $qq(1) ?? [];
    $pgTypes = array_column($pg('SELECT type, COUNT(*) AS n FROM events GROUP BY type'), 'n', 'type');
    $chTypes = array_column($byType, 'total', 'type');
    ksort($pgTypes); ksort($chTypes);
    $desc = array_column($byType, 'total'); $sorted = $desc; rsort($sorted);
    check('1. по типам: числа совпадают с PostgreSQL, типы от частых к редким (4.1)', $byType !== [] && $pgTypes == $chTypes && $desc === $sorted, json_encode(array_slice($byType, 0, 3)));

    $days = $qq(2) ?? [];
    $dates = array_column($days, 'day'); $datesSorted = $dates; sort($datesSorted);
    $ts = time() - 14 * 86400;
    $pgDays = (int) $db->query("SELECT COUNT(*) FROM events WHERE occurred_at >= to_timestamp($ts)")->fetchColumn();
    check('2. по дням: сумма равна числу событий за 14 дней (с допуском в 2 события на границе), даты по возрастанию, не больше 15 дней (4.2)',
        $days !== [] && abs(array_sum(array_column($days, 'total')) - $pgDays) <= 2 && $dates === $datesSorted && count($days) <= 15, 'сумма ' . array_sum(array_column($days, 'total')) . ', в PostgreSQL ' . $pgDays);

    $top = $qq(3) ?? [];
    $pgTop = $pg('SELECT u.name, COUNT(*) AS n FROM events e JOIN users u ON u.id = e.user_id GROUP BY u.id, u.name ORDER BY n DESC LIMIT 1')[0] ?? [];
    check('3. самые активные: не больше пяти, первым идёт тот же участник с тем же числом действий, что в PostgreSQL (4.3)',
        $top !== [] && count($top) <= 5 && ($top[0]['name'] ?? '') === ($pgTop['name'] ?? '?') && (int) ($top[0]['actions'] ?? -1) === (int) ($pgTop['n'] ?? -2), json_encode($top[0] ?? [], JSON_UNESCAPED_UNICODE));

    $cat = $qq(4) ?? [];
    $ts7 = time() - 7 * 86400;
    $pgCat = array_column($pg("SELECT category, COUNT(*) AS n FROM events WHERE occurred_at >= to_timestamp($ts7) GROUP BY category"), 'n', 'category');
    $chCat = array_column($cat, 'total', 'category');
    $near = $pgCat !== [] && count($chCat) === count($pgCat) && count(array_filter($pgCat, fn($n, $c) => abs($n - ($chCat[$c] ?? -99)) <= 2, ARRAY_FILTER_USE_BOTH)) === count($pgCat);   // числа по каждой категории (допуск 2 на границе периода)
    check('4. категории за 7 дней: числа совпадают с PostgreSQL, доли в сумме около 100 % (4.4)', $near && abs(array_sum(array_column($cat, 'percent')) - 100) < 0.5, json_encode($cat, JSON_UNESCAPED_UNICODE));

    $hours = $qq(5) ?? [];
    $hh = array_column($hours, 'hour');
    $pgHours = $pg("SELECT EXTRACT(HOUR FROM occurred_at AT TIME ZONE 'UTC')::int AS hour, COUNT(*) AS total FROM events GROUP BY 1 ORDER BY 1");
    check('Число событий за каждый час совпадает с PostgreSQL', $pgHours === $hours && $hours !== []);
    check('5. часы пик: сумма равна числу событий, часы по возрастанию, максимум приходится на рабочие часы 9–16 (UTC) (4.5)',
        $hours !== [] && array_sum(array_column($hours, 'total')) === $total && $hh === array_values(array_unique($hh)) && $hh === (function () use ($hh) { $s = $hh; sort($s); return $s; })()
        && in_array((int) ($hours[array_search(max(array_column($hours, 'total')), array_column($hours, 'total'))]['hour'] ?? -1), range(9, 16), true));

    $err = $qq(0) ?? [];
    check('0. (пример) доля ошибок по дням — число от 0 до 100', $err !== [] && count(array_filter($err, fn($x) => $x['error_percent'] < 0 || $x['error_percent'] > 100)) === 0);
    $s6 = $qq(6) ?? [];
    $pgPushkin = (int) $db->query("SELECT COUNT(*) FROM events WHERE type = 'search' AND details->>'q' = 'Пушкин'")->fetchColumn();
    check('6. (пример) поисковые запросы: самый частый — «Пушкин», число совпадает с PostgreSQL', $s6 !== [] && ($s6[0]['query'] ?? '') === 'Пушкин' && (int) ($s6[0]['searches'] ?? -1) === $pgPushkin, json_encode($s6[0] ?? [], JSON_UNESCAPED_UNICODE));

    // ---------------------------------------------------------------------
    section('21. Grafana: источник данных и информационная панель (шаг 5)');
    // ---------------------------------------------------------------------
    $dashFile = $root . '/grafana/dashboards/events.json';
    $dash = is_file($dashFile) ? json_decode((string) file_get_contents($dashFile), true) : null;
    check('файл grafana/dashboards/events.json — корректный JSON информационной панели', is_array($dash) && isset($dash['panels']) && ($dash['uid'] ?? '') !== '');
    $panels = [];
    foreach (($dash['panels'] ?? []) as $p) {                    // панели бывают вложены в «строки» (row)
        foreach (($p['type'] ?? '') === 'row' ? ($p['panels'] ?? []) : [$p] as $inner) {
            $panels[] = $inner;
        }
    }
    $types = array_unique(array_column($panels, 'type'));
    $needed = ['barchart' => 'столбчатая диаграмма (Bar chart)', 'timeseries' => 'линейный график (Time series)', 'piechart' => 'круговая диаграмма (Pie chart)', 'table' => 'таблица (Table)'];
    $missing = array_values(array_diff_key($needed, array_flip($types)));
    check('на панели есть столбчатая диаграмма, линейный график, круговая диаграмма и таблица (задание 5.1)', $missing === [], 'не хватает: ' . implode(', ', $missing));
    $queries = [];
    foreach ($panels as $p) {
        foreach (($p['targets'] ?? []) as $tg) {
            if (!empty($tg['rawSql'])) {
                $queries[] = ['panel' => $p['title'] ?? '?', 'target' => $tg];
            }
        }
    }
    $okDs = $queries !== [] && count(array_filter($queries, fn($q) => ($q['target']['datasource']['uid'] ?? '') === 'clickhouse-events' && stripos($q['target']['rawSql'], 'events') !== false)) === count($queries);
    check('у каждой визуализации свой SQL-запрос к таблице events и источник данных clickhouse-events (задание 5.1)', $okDs && count($queries) >= 4, 'запросов в панелях: ' . count($queries));
    check('запросы привязаны к периоду панели: есть условие $__timeFilter(occurred_at)', $queries !== [] && count(array_filter($queries, fn($q) => str_contains($q['target']['rawSql'], '$__timeFilter(occurred_at)'))) >= max(1, count($queries) - 2));

    $grafana = 'http://127.0.0.1:' . (getenv('GRAFANA_PORT') ?: '3014');
    $gcall = function (string $method, string $path, ?array $body = null) use ($grafana): array {
        $ctx = stream_context_create(['http' => ['method' => $method, 'timeout' => 20, 'ignore_errors' => true,
            'header' => "Authorization: Basic " . base64_encode('admin:admin') . "\r\nContent-Type: application/json", 'content' => $body === null ? '' : json_encode($body)]]);
        $text = @file_get_contents($grafana . $path, false, $ctx);
        return ['ok' => $text !== false, 'json' => $text === false ? null : json_decode($text, true)];
    };
    if (!$gcall('GET', '/api/health')['ok']) {
        echo "  ----  Grafana не запущена ($grafana): живая проверка пропущена (docker compose up -d grafana, подождите около минуты)\n";
    } else {
        $h = $gcall('POST', '/api/datasources/uid/clickhouse-events/health');
        check('Grafana: источник данных ClickHouse создан автоматически (provisioning) и работает', ($h['json']['status'] ?? '') === 'OK', json_encode($h['json'], JSON_UNESCAPED_UNICODE));
        $failedPanels = [];
        foreach ($queries as $q) {
            $r = $gcall('POST', '/api/ds/query', ['queries' => [$q['target'] + ['intervalMs' => 3600000, 'maxDataPoints' => 500]], 'from' => 'now-30d', 'to' => 'now']);
            $res = $r['json']['results']['A'] ?? [];
            if (!$r['ok'] || isset($res['error']) || empty($res['frames'][0]['data']['values'][0])) {
                $failedPanels[] = $q['panel'];
            }
        }
        check('Grafana выполняет запросы всех панелей из файла и получает данные', $failedPanels === [], 'без данных или с ошибкой: ' . implode('; ', $failedPanels));
    }

    // ---------------------------------------------------------------------
    section('22. Свои проверки аналитики');
    // ---------------------------------------------------------------------
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/reset-db.php') . ' > ' . $devNull);
    $admin = login('vika@example.com');
    Queue::flush();
    Queue::redis()->del('export:scheduled', 'export:lock');
    $created = call('POST', '/api/borrows', ['book_id' => 1, 'reader_id' => 2, 'due_date' => date('Y-m-d', strtotime('+7 days'))], $admin);
    $newId = $created['json']['id'] ?? 0;
    call('GET', '/api/search?q=' . rawurlencode('Дубровский'), null, $admin, null, false, true);
    runWorker();
    $row = $chq("SELECT count() AS n FROM events WHERE type = 'borrow_created' AND entity_id = {id:UInt32}", ['id' => $newId])[0]['n'] ?? 0;
    check('сквозная проверка: созданная в приложении выдача через очередь и воркер оказалась в ClickHouse', $row === 1, "строк в ClickHouse: $row");
    $found = $chq("SELECT JSONExtractString(details, 'q') AS q FROM events WHERE type = 'search' ORDER BY id DESC LIMIT 1")[0]['q'] ?? '';
    check('поисковый запрос попал в ClickHouse: в details сохранён текст запроса', $found === 'Дубровский', "запрос в ClickHouse: «{$found}»");
    $returned = call('PATCH', "/api/borrows/$newId", ['status' => 'returned'], $admin);
    runWorker();
    $change = $chq("SELECT user_role, entity_type FROM events WHERE type = 'borrow_updated' AND entity_id = {id:UInt32}", ['id' => $newId]);
    check('возврат книги записан с ролью сотрудника и номером выдачи', $returned['status'] === 200 && $change === [['user_role' => 'admin', 'entity_type' => 'borrow']]);
    $searches = $chq("SELECT count() AS n FROM events WHERE type = 'search' AND JSONExtractString(details, 'engine') = 'postgres' AND JSONExtractUInt(details, 'found') = 1");
    check('в журнале есть поиск по названию через PostgreSQL с одним результатом', ($searches[0]['n'] ?? 0) === 1);

}

// ---------------------------------------------------------------------
echo "\nИтого: $passed прошло, $failed не прошло\n";
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/reset-db.php') . ' > ' . $devNull);   // убираем за собой
exit($failed === 0 ? 0 : 1);
