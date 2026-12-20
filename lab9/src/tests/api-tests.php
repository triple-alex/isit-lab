<?php
// tests/api-tests.php — автоматические тесты API (комплексная проверка серверной части).
//
// Запуск (сервер должен быть запущен: php -S localhost:8000 -t public):
//     php tests/api-tests.php
//     php tests/api-tests.php http://localhost:8000     # другой адрес сервера
//
// Тест — это запрос и проверка ответа. Каждая проверка печатает PASS (прошла) или FAIL (не прошла) и пояснение.
// В начале база данных возвращается к исходному состоянию (bin/reset-db.php), поэтому тесты можно запускать сколько угодно раз.
// Код завершения 0 — все проверки прошли, 1 — есть ошибки (удобно для автоматического запуска).

declare(strict_types=1);

$base = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$root = dirname(__DIR__);

// ---------------------------------------------------------------------
// Инструменты теста (ГОТОВО)
// ---------------------------------------------------------------------

// Отправляет запрос. Возвращает ['status' => 200, 'headers' => [...], 'json' => [...], 'body' => '...'].
function call(string $method, string $path, ?array $body = null, ?string $token = null, ?string $rawBody = null): array
{
    global $base;
    $headers = ['Accept: application/json'];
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
        fwrite(STDERR, "Не удалось подключиться к $base. Запущен ли сервер (php -S localhost:8000 -t public)?\n");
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

section('4. Справочники и завершение сессии');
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
expectStatus('Выход', 204, call('POST', '/api/auth/logout', null, $user));
expectStatus('Отозванный токен', 401, call('GET', '/api/borrows', null, $user));
$db->exec("UPDATE auth_tokens SET expires_at = now() - interval '1 hour'");
expectStatus('Истёкший токен', 401, call('GET', '/api/borrows', null, $admin));

foreach (['schema', 'seed'] as $script) {
    $db->exec(file_get_contents("$root/sql/$script.sql"));
}
echo "\nИтого: $passed прошло, $failed не прошло\n";
exit($failed === 0 ? 0 : 1);
