<?php
// app/Core/Events.php — журнал событий приложения (лаборатория №12).
//
// Событие — запись о том, что произошло в системе: «Алексей вошёл», «Вика удалила книгу 5», «сервер вернул ошибку».
// Журнал — таблица events в PostgreSQL. По ней видно, что происходит с приложением, и из неё считается аналитика
// (кто и как часто работает, где бывают ошибки). Событие пишется в обработчике запроса сразу, в той же базе.
//
// Главное правило: журнал не должен ломать приложение. Если записать событие не удалось (база на секунду недоступна,
// ошибка в данных), ошибка уходит в журнал ошибок PHP (error_log), а запрос пользователя продолжает работать.
// Второе правило: в событие нельзя класть секреты (пароли, токены): журнал читают многие, а хранится он долго.

declare(strict_types=1);

namespace App\Core;

use App\Jobs\Jobs;

final class Events
{
    // Какие события бывают и к какой категории относятся (ГОТОВО).
    //   auth   — вход и выход,   data — изменение данных,   system — ошибки и сбои самого приложения
    public const TYPES = [
        'search' => 'search',
        'login'           => 'auth',     // успешный вход
        'logout'          => 'auth',     // выход
        'login_failed'    => 'auth',     // неудачная попытка входа
        'borrow_created' => 'data',
        'borrow_updated' => 'data',
        'borrow_deleted' => 'data',
        'book_created' => 'data',
        'book_updated' => 'data',
        'book_deleted' => 'data',
        'reader_created' => 'data',
        'reader_updated' => 'data',
        'reader_deleted' => 'data',
        'server_error'    => 'system',   // ответ 500 или 503
    ];

    // Ключи, значения которых нельзя записывать в журнал.
    public const SECRET_KEYS = ['password', 'password_hash', 'token', 'authorization', 'secret', 'access_token', 'refresh_token', 'api_key', 'cookie', 'set-cookie'];

    // Номер запроса (ГОТОВО): 16 случайных символов, одинаковые у всех событий одного запроса.
    // Он же отдаётся клиенту в заголовке X-Request-Id: по нему событие в журнале связывают с конкретным запросом.
    public static function requestId(): string
    {
        static $id = null;
        return $id ??= bin2hex(random_bytes(8));
    }

    // Записывает событие в журнал.
    //   $type        — тип из Events::TYPES ('login', 'borrow_created', ...)
    //   $description — короткое описание словами: «Вход в систему: Вика»
    //   $options     — необязательные данные:
    //       'user_id'     — кто выполнил действие (если не указан, берётся вошедший участник из токена запроса)
    //       'entity_type' — над чем выполнено действие ('borrow', 'book', 'reader', 'user')
    //       'entity_id'   — номер объекта
    //       'details'     — любые дополнительные данные (массив): они сохраняются как JSON; секретные ключи удаляются
    public static function log(string $type, string $description, array $options = []): void
    {
        try {
            if (!isset(self::TYPES[$type])) {
                error_log('Журнал событий: неизвестный тип «' . $type . '»');
                return;                                                  // неизвестный тип не записываем, но и не падаем
            }
            $userId = array_key_exists('user_id', $options) ? $options['user_id'] : (current_user()['id'] ?? null);
            $details = self::clean($options['details'] ?? []);

            $stmt = Database::connection()->prepare(
                'INSERT INTO events (type, category, user_id, entity_type, entity_id, description, details, ip, request_id)
                 VALUES (:type, :category, :user_id, :entity_type, :entity_id, :description, :details, :ip, :request_id)'
            );
            $stmt->execute([
                'type'        => $type,
                'category'    => self::TYPES[$type],
                'user_id'     => $userId,
                'entity_type' => $options['entity_type'] ?? null,
                'entity_id'   => $options['entity_id'] ?? null,
                'description' => $description,
                'details'     => json_encode($details === [] ? new \stdClass() : $details, JSON_UNESCAPED_UNICODE),
                'ip'          => $_SERVER['REMOTE_ADDR'] ?? null,         // из консоли (воркер, скрипты) адреса нет: будет NULL
                'request_id'  => self::requestId(),
            ]);
        } catch (\Throwable $e) {
            error_log('Журнал событий: не удалось записать «' . $type . '»: ' . $e->getMessage());   // запрос пользователя продолжается
            return;
        }
        self::scheduleExport();                                          // событие записано: просим воркера перенести его в ClickHouse
    }

    // Просит воркера перенести новые события в ClickHouse (лабораторная работа №14).
    // Задача в очередь ставится НЕ на каждое событие: когда событий много, это тысячи одинаковых задач. Достаточно одной ожидающей:
    // когда воркер до неё дойдёт, он перенесёт сразу все накопившиеся события. Это называется «склейка» задач.
    public static function scheduleExport(): void
    {
        if (!config('clickhouse')['enabled']) {
            return;                                                      // выгрузка выключена (CLICKHOUSE_ENABLED=0)
        }
        try {
            // SET ... NX EX 60: записать ключ, только если его ещё нет (NX), и пусть он сам исчезнет через 60 секунд (EX).
            // Команда вернёт true только тому, кто записал ключ первым: он и ставит задачу. Воркер удаляет ключ, когда берётся за дело.
            if (Queue::redis()->set('export:scheduled', '1', ['nx', 'ex' => 60])) {
                Jobs::dispatch('events_export', []);
            }
        } catch (\Throwable $e) {
            error_log('Журнал событий: выгрузка не поставлена в очередь: ' . $e->getMessage());   // запрос пользователя продолжается
        }
    }

    // Удаляет из дополнительных данных секретные ключи (пароли, токены), в том числе во вложенных массивах.
    // Имена ключей сравниваются без учёта регистра: 'Password' и 'PASSWORD' тоже секретные.
    public static function clean(array $details): array
    {
        $clean = [];
        foreach ($details as $key => $value) {
            if (is_string($key) && in_array(strtolower(trim($key)), self::SECRET_KEYS, true)) {
                continue;                                                // секретный ключ: пропускаем вместе со значением
            }
            $clean[$key] = is_array($value) ? self::clean($value) : $value;   // вложенные массивы чистим так же
        }
        return $clean;
    }

    public static function change(string $entity, string $action, array $item, ?array $before = null): void
    {
        $names = ['borrow' => 'Выдача', 'book' => 'Книга', 'reader' => 'Читатель'];
        $verbs = ['created' => 'создание', 'updated' => 'изменение', 'deleted' => 'удаление'];
        $fields = match ($entity) {
            'borrow' => ['reader_id', 'book_id', 'status', 'due_date'],
            'book' => ['title', 'author', 'genre', 'year'],
            'reader' => ['name', 'card_number'],
        };
        $details = match ($entity) {
            'borrow' => ['title' => $item['book_title'], 'reader_id' => $item['reader_id']],
            'book' => ['title' => $item['title']],
            'reader' => ['card_number' => $item['card_number']],
        };
        if ($before !== null) {
            $details['changed'] = array_values(array_filter($fields, fn($key) => $before[$key] !== $item[$key]));
            if (in_array('status', $details['changed'], true)) {
                $details['status'] = [$before['status'], $item['status']];
            }
        }
        self::log($entity . '_' . $action, $names[$entity] . ' №' . $item['id'] . ': ' . $verbs[$action], [
            'entity_type' => $entity,
            'entity_id' => $item['id'],
            'details' => $details,
        ]);
    }
}
