# Очередь фоновых задач

## Данные в Redis

Для очереди и кеша используются разные префиксы. Очистка ключей `library11:cache:*` при замерах кеша сохраняет задачи.

| Ключ | Тип | Назначение |
|---|---|---|
| `library11:queue:default` | Список | Новые задачи |
| `library11:queue:default:processing` | Список | Задачи, которые воркер взял в работу |
| `library11:queue:default:delayed` | Упорядоченное множество | Повторы с указанием времени следующей попытки |
| `library11:queue:default:dead` | Список | Задачи, исчерпавшие три попытки |

Пример сообщения о возврате книги из [проверки очереди](../images/02-waiting.png).

```json
{
  "id": "5ea06ad556a07803",
  "type": "notification",
  "payload": {
    "borrow_id": 1,
    "title": "Война и мир",
    "old_status": "issued",
    "new_status": "returned",
    "actor_name": "Алексей"
  },
  "attempts": 0,
  "created_at": "2026-12-21T07:55:23+00:00"
}
```

Поле `attempts` хранит число неудачных попыток. При ошибке в сообщение добавляется поле `error`. Для типа `report` достаточно номера заявки в поле `payload.report_id`. Номер задания Redis и номер заявки в PostgreSQL используются отдельно.

## Получение и подтверждение

1. [Queue::push](../src/app/Core/Queue.php) добавляет JSON слева командой `LPUSH`.
2. Воркер проверяет время отложенных задач. Для каждой готовой задачи он выполняет `ZREM` и `LPUSH` в одной транзакции Redis.
3. Команда `BLMOVE RIGHT LEFT` забирает старейшее задание справа и сразу переносит его в `processing`. Если очередь пуста, воркер ждёт до двух секунд.
4. [Jobs::run](../src/app/Jobs/Jobs.php) выбирает обработчик по полю `type`. После успеха воркер удаляет исходную строку из `processing` командой `LREM` и пишет в журнал номер задачи и время работы.
5. При ошибке воркер сохраняет задачу в `delayed` или `dead` и затем подтверждает исходную строку. Перед второй попыткой задана пауза 2 секунды, перед третьей 4 секунды. Другие задачи в это время доступны для обработки.

При запуске [воркер](../src/bin/worker.php) командой `LMOVE` возвращает незавершённые задачи из `processing` в основной список. Для этой схемы используется один воркер. Второй экземпляр при запуске мог бы забрать задание, которое ещё выполняется.

## Повторная обработка

При сохранности данных в Redis задача может выполниться несколько раз. Например, воркер успел записать уведомление в PostgreSQL и завершился до подтверждения.

[NotificationJob](../src/app/Jobs/NotificationJob.php) сохраняет уведомления администраторов в таблице `notifications`. Уникальная пара `job_id, user_id` и `ON CONFLICT DO NOTHING` защищают от повторной записи. Сообщение содержит название и состояние книги на момент изменения. Если выдачу уже удалили, ссылка на неё будет пустой, а текст сохранится.

[ReportJob](../src/app/Jobs/ReportJob.php) переводит заявку из `queued` в `processing` и читает выдачи на момент формирования отчёта. В CSV входят номер выдачи, читатель, книга, срок возврата и состояние. Разделитель полей `;`, кодировка UTF-8 с BOM. Воркер записывает временный файл, переименовывает его в `storage/reports/report-{id}.csv` и сохраняет статус `done` и число строк. При повторе готовая заявка пропускается. После последней неудачной попытки она получает статус `failed`.

## Получение результата

Все запросы требуют входа. В заголовке `Authorization` передаётся токен сотрудника.

| Запрос | Результат |
|---|---|
| `PATCH` или `PUT /api/borrows/{id}` | 200 и обновлённая выдача. При смене состояния заголовок `X-Job-Id` содержит номер поставленной задачи |
| `GET /api/notifications` | 200 и последние 50 уведомлений текущего пользователя |
| `POST /api/reports` | 202, заявка и её адрес в `Location` |
| `GET /api/reports/{id}` | 200, состояние заявки, имя файла и число строк после завершения |
| `GET /api/reports/{id}/download` | 200 и CSV, до готовности 409 |

Заявку и файл может получить автор или администратор. Без входа сервер отвечает 401, при недостатке прав 403, при отсутствии заявки 404. Файл хранится за пределами `public`.

## Проверка в PowerShell

В папке `lab11/src` при работающем сервере и воркере можно выполнить команды ниже. Для проверки уведомления сначала нужно отметить возврат книги в браузере.

```powershell
$api = 'http://127.0.0.1:8011/api'
$login = Invoke-RestMethod "$api/auth/login" -Method Post -ContentType application/json -Body '{"email":"vika@example.com","password":"123456"}'
$headers = `{Authorization = "Bearer $($login.token)"}
Invoke-RestMethod "$api/notifications" -Headers $headers
$report = Invoke-RestMethod "$api/reports" -Method Post -Headers $headers -ContentType application/json -Body '{}'
$url = "$api/reports/$($report.id)"
$report.status
do {
    Start-Sleep -Milliseconds 500
    $state = Invoke-RestMethod $url -Headers $headers
    $state.status
} while ($state.status -in 'queued','processing')
if ($state.status -eq 'done') {
    Invoke-WebRequest "$url/download" -Headers $headers -OutFile "$env:TEMP\borrows.csv"
    Get-Content "$env:TEMP\borrows.csv" -Encoding UTF8
}
```

## Проверка сбоев

Перед экспериментами нужно остановить постоянный воркер. В новом терминале используются те же настройки PHP, что и при запуске сервера.

```powershell
php bin/queue-demo.php --fail
php bin/worker.php --until-empty
php bin/queue-stats.php --dead
php bin/queue-demo.php --flaky
php bin/worker.php --until-empty
```

Первая задача остаётся в мёртвой очереди. Вторая завершается с третьей попытки. Для аварийной остановки в Windows используется номер процесса, который вернул `Start-Process`.

```powershell
php bin/queue-demo.php --slow
$worker = Start-Process php -ArgumentList 'bin/worker.php --once' -WindowStyle Hidden -PassThru
Start-Sleep -Seconds 2
Stop-Process -Id $worker.Id -Force
php bin/queue-stats.php
php bin/worker.php --until-empty
```

## Ограничения

В Windows расширение `pcntl` отсутствует. Перед обычной остановкой через Ctrl+C стоит дождаться завершения текущего задания. В системах с `pcntl` обработчики SIGINT и SIGTERM позволяют закончить текущую задачу и выйти из цикла.

В локальной конфигурации Redis хранит данные в памяти. Восстановление после остановки воркера требует работающего Redis. При недоступной очереди изменение выдачи сохраняется, а ошибка постановки уведомления попадает в журнал сервера. При заказе отчёта в этом случае заявка получает статус `failed`, сервер возвращает 503.
