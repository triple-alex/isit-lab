# REST API библиотеки

Базовый адрес `http://localhost:8000`. Тело POST, PUT и PATCH передаётся как JSON-объект с заголовком `Content-Type: application/json`. PUT и PATCH по шаблону работают одинаково: присланные поля заменяются, остальные сохраняются. Номер записи присваивает сервер.

## Конечные точки

| Метод | URL | Назначение | Параметры запроса | Код успеха | Ошибки запроса |
|---|---|---|---|---|---|
| GET | `/api/borrows` | Список выдач | `status`, `reader_id` (необязательные) | 200 | 422 |
| GET | `/api/borrows/{id}` | Просмотр по номеру | `id` в пути | 200 | 404 |
| POST | `/api/borrows` | Создать выдачу | JSON: `reader_id`, `book_title`, `due_date` обязательны. `status` необязателен | 201 | 400, 422 |
| PUT | `/api/borrows/{id}` | Изменить поля | `id` в пути, JSON с изменяемыми полями | 200 | 400, 404, 422 |
| PATCH | `/api/borrows/{id}` | Изменить поля | `id` в пути, JSON с изменяемыми полями | 200 | 400, 404, 422 |
| DELETE | `/api/borrows/{id}` | Удалить запись | `id` в пути | 204 | 404 |
| GET | `/api/readers` | Список читателей | Нет | 200 | Нет |
| GET | `/api/readers/{id}` | Просмотр по номеру | `id` в пути | 200 | 404 |
| POST | `/api/readers` | Создать читателя | JSON: `name`, `card_number` обязательны | 201 | 400, 422 |
| PUT | `/api/readers/{id}` | Изменить поля | `id` в пути, JSON с изменяемыми полями | 200 | 400, 404, 422 |
| PATCH | `/api/readers/{id}` | Изменить поля | `id` в пути, JSON с изменяемыми полями | 200 | 400, 404, 422 |
| DELETE | `/api/readers/{id}` | Удалить запись | `id` в пути | 204 | 404, 409 |
| GET | `/api/books` | Список книг | Нет | 200 | Нет |
| GET | `/api/books/{id}` | Просмотр по номеру | `id` в пути | 200 | 404 |
| POST | `/api/books` | Создать книгу | JSON: `title`, `author`, `year`, `genre` обязательны | 201 | 400, 422 |
| PUT | `/api/books/{id}` | Изменить поля | `id` в пути, JSON с изменяемыми полями | 200 | 400, 404, 422 |
| PATCH | `/api/books/{id}` | Изменить поля | `id` в пути, JSON с изменяемыми полями | 200 | 400, 404, 422 |
| DELETE | `/api/books/{id}` | Удалить запись | `id` в пути | 204 | 404 |
| GET | `/api/readers/{id}/borrows` | Выдачи читателя | `id` читателя в пути | 200 | 404 |

## Поля и параметры

- **Выдача.** `reader_id` содержит номер существующего читателя. `book_title` содержит не менее трёх символов. `due_date` содержит календарную дату в формате ГГГГ-ММ-ДД. Поле `status` принимает `issued`, `overdue` или `returned`. При создании без состояния применяется `issued`.
- **Читатель.** `name` содержит не менее двух символов. `card_number` содержит номер билета в виде непустой строки с сохранением начальных нулей.
- **Книга.** `title`, `author` и `genre` содержат непустые строки. `year` содержит целый год от 1 до 9999.
- **Путь.** `{id}` содержит положительный целый номер записи. Во вложенном маршруте это номер читателя.
- **Фильтры.** У `GET /api/borrows` есть два необязательных параметра: одна строка `status` и положительный целый номер `reader_id`. Пустое значение отключает соответствующий фильтр. Если заданы оба параметра, применяются оба. Если совпадений нет, возвращается `[]` с кодом 200. Массив вместо одного значения или некорректный формат номера дают 422.

- **Обновление.** Для PUT и PATCH обязательно тело в виде JSON-объекта. Все поля записи в нём необязательны. Переданные поля проверяются вместе с сохранёнными значениями. Поле `id` в теле не меняет номер записи.

## Ошибки

Коды 405 и 500 общие для конечных точек. Ошибки отдельных операций указаны в таблице выше.

| Код | Когда возвращается |
|---|---|
| 400 | Пустое тело, некорректный JSON или значение верхнего уровня другого типа. |
| 404 | Маршрут, запись или читатель во вложенном маршруте не найдены. |
| 405 | Метод для этого адреса не зарегистрирован. В `Allow` перечислены допустимые методы. |
| 409 | У удаляемого читателя есть выдачи. |
| 422 | Поля или формат фильтра не прошли проверку. В `errors` перечислены ошибки по полям. |
| 500 | Внутренняя ошибка сервера. |

## Выдачи

### Список

Запрос

```http
GET /api/borrows
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

[
  {"id":1,"reader_id":1,"book_title":"Война и мир","due_date":"2026-11-01","status":"issued"},
  {"id":2,"reader_id":2,"book_title":"Капитанская дочка","due_date":"2026-10-10","status":"overdue"},
  {"id":3,"reader_id":3,"book_title":"Мастер и Маргарита","due_date":"2026-10-15","status":"returned"},
  {"id":4,"reader_id":3,"book_title":"Преступление и наказание","due_date":"2026-11-05","status":"issued"},
  {"id":5,"reader_id":2,"book_title":"Евгений Онегин","due_date":"2026-10-08","status":"overdue"},
  {"id":6,"reader_id":1,"book_title":"Дубровский","due_date":"2026-10-16","status":"returned"},
  {"id":7,"reader_id":2,"book_title":"Отцы и дети","due_date":"2026-11-08","status":"issued"}
]
```

### Создание

Запрос

```http
POST /api/borrows
Content-Type: application/json

{"reader_id":1,"book_title":"Белый клык","due_date":"2027-01-20"}
```

Ответ

```http
HTTP/1.1 201 Created
Location: /api/borrows/8
Content-Type: application/json; charset=utf-8

{"id":8,"reader_id":1,"book_title":"Белый клык","due_date":"2027-01-20","status":"issued"}
```

### Просмотр по номеру

Запрос

```http
GET /api/borrows/8
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"id":8,"reader_id":1,"book_title":"Белый клык","due_date":"2027-01-20","status":"issued"}
```

### Изменение через PUT

Запрос

```http
PUT /api/borrows/8
Content-Type: application/json

{"reader_id":2,"book_title":"Белый клык","due_date":"2027-01-25","status":"issued"}
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"id":8,"reader_id":2,"book_title":"Белый клык","due_date":"2027-01-25","status":"issued"}
```

### Изменение через PATCH

Запрос

```http
PATCH /api/borrows/8
Content-Type: application/json

{"status":"returned"}
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"id":8,"reader_id":2,"book_title":"Белый клык","due_date":"2027-01-25","status":"returned"}
```

### Удаление

Запрос

```http
DELETE /api/borrows/8
```

Ответ

```http
HTTP/1.1 204 No Content
```

## Читатели

### Список

Запрос

```http
GET /api/readers
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

[
  {"id":1,"name":"Иванов Иван Иванович","card_number":"001"},
  {"id":2,"name":"Петров Пётр Петрович","card_number":"002"},
  {"id":3,"name":"Смирнова Анна Сергеевна","card_number":"003"}
]
```

### Создание

Запрос

```http
POST /api/readers
Content-Type: application/json

{"name":"Иван Петров","card_number":"004"}
```

Ответ

```http
HTTP/1.1 201 Created
Location: /api/readers/4
Content-Type: application/json; charset=utf-8

{"id":4,"name":"Иван Петров","card_number":"004"}
```

### Просмотр по номеру

Запрос

```http
GET /api/readers/4
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"id":4,"name":"Иван Петров","card_number":"004"}
```

### Изменение через PUT

Запрос

```http
PUT /api/readers/4
Content-Type: application/json

{"name":"Иван Иванович Петров","card_number":"010"}
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"id":4,"name":"Иван Иванович Петров","card_number":"010"}
```

### Изменение через PATCH

Запрос

```http
PATCH /api/readers/4
Content-Type: application/json

{"card_number":"011"}
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"id":4,"name":"Иван Иванович Петров","card_number":"011"}
```

### Удаление

Запрос

```http
DELETE /api/readers/4
```

Ответ

```http
HTTP/1.1 204 No Content
```

## Книги

### Список

Запрос

```http
GET /api/books
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

[
  {"id":1,"title":"Война и мир","author":"Лев Толстой","year":1869,"genre":"Роман"},
  {"id":2,"title":"Капитанская дочка","author":"Александр Пушкин","year":1836,"genre":"Историческая проза"},
  {"id":3,"title":"Мастер и Маргарита","author":"Михаил Булгаков","year":1967,"genre":"Роман"},
  {"id":4,"title":"Преступление и наказание","author":"Фёдор Достоевский","year":1866,"genre":"Роман"},
  {"id":5,"title":"Евгений Онегин","author":"Александр Пушкин","year":1833,"genre":"Роман в стихах"}
]
```

### Создание

Запрос

```http
POST /api/books
Content-Type: application/json

{"title":"Белый клык","author":"Джек Лондон","year":1906,"genre":"Приключения"}
```

Ответ

```http
HTTP/1.1 201 Created
Location: /api/books/6
Content-Type: application/json; charset=utf-8

{"id":6,"title":"Белый клык","author":"Джек Лондон","year":1906,"genre":"Приключения"}
```

### Просмотр по номеру

Запрос

```http
GET /api/books/6
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"id":6,"title":"Белый клык","author":"Джек Лондон","year":1906,"genre":"Приключения"}
```

### Изменение через PUT

Запрос

```http
PUT /api/books/6
Content-Type: application/json

{"title":"Белый клык","author":"Джек Лондон","year":1906,"genre":"Роман"}
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"id":6,"title":"Белый клык","author":"Джек Лондон","year":1906,"genre":"Роман"}
```

### Изменение через PATCH

Запрос

```http
PATCH /api/books/6
Content-Type: application/json

{"genre":"Приключения"}
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"id":6,"title":"Белый клык","author":"Джек Лондон","year":1906,"genre":"Приключения"}
```

### Удаление

Запрос

```http
DELETE /api/books/6
```

Ответ

```http
HTTP/1.1 204 No Content
```

## Выдачи конкретного читателя

Запрос

```http
GET /api/readers/2/borrows
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

[
  {"id":2,"reader_id":2,"book_title":"Капитанская дочка","due_date":"2026-10-10","status":"overdue"},
  {"id":5,"reader_id":2,"book_title":"Евгений Онегин","due_date":"2026-10-08","status":"overdue"},
  {"id":7,"reader_id":2,"book_title":"Отцы и дети","due_date":"2026-11-08","status":"issued"}
]
```

## Выдачи по состоянию и читателю

Запрос

```http
GET /api/borrows?status=overdue&reader_id=2
```

Ответ

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

[
  {"id":2,"reader_id":2,"book_title":"Капитанская дочка","due_date":"2026-10-10","status":"overdue"},
  {"id":5,"reader_id":2,"book_title":"Евгений Онегин","due_date":"2026-10-08","status":"overdue"}
]
```

## Примеры ошибочных ответов

### 400

Запрос

```http
POST /api/borrows
Content-Type: application/json

{
```

Ответ

```http
HTTP/1.1 400 Bad Request
Content-Type: application/json; charset=utf-8

{"error":"Тело запроса должно быть корректным JSON-объектом"}
```

### 404

Запрос

```http
GET /api/borrows/8
```

Ответ

```http
HTTP/1.1 404 Not Found
Content-Type: application/json; charset=utf-8

{"error":"Выдача не найдена"}
```

### 405

Запрос

```http
DELETE /api/borrows
```

Ответ

```http
HTTP/1.1 405 Method Not Allowed
Allow: GET, POST
Content-Type: application/json; charset=utf-8

{"error":"Метод DELETE для этого адреса не поддерживается"}
```

### 409

Запрос

```http
DELETE /api/readers/1
```

Ответ

```http
HTTP/1.1 409 Conflict
Content-Type: application/json; charset=utf-8

{"error":"Нельзя удалить читателя, у которого есть выдачи"}
```

### 422

Запрос

```http
GET /api/borrows?reader_id=2x
```

Ответ

```http
HTTP/1.1 422 Unprocessable Content
Content-Type: application/json; charset=utf-8

{"error":"Ошибка проверки данных","errors":{"reader_id":"Укажите номер читателя"}}
```
