# Лабораторная работа №7
## Проектирование REST API

**Цель работы:** Спроектировать ресурсы библиотеки, реализовать операции REST API и проверить ответы сервера.

Вариант №2. Информационная система библиотеки.

## 1. Запуск приложения

Для запуска приложения требуется PHP 8.2 или новее с расширениями `json` и `mbstring`. В корне репозитория необходимо выполнить следующие команды.

```powershell
cd lab7/src
php -S localhost:8000 -t public
```

Приложение доступно по адресу [http://localhost:8000](http://localhost:8000/). Запросы к API используют тот же адрес с префиксом `/api`.

## 2. Ресурсы

| Ресурс | Адреса | Методы | Назначение | Формат | Поля |
|---|---|---|---|---|---|
| Выдачи | `/api/borrows`, `/api/borrows/{id}` | GET, POST, PUT, PATCH, DELETE | Учёт выданных книг, сроков возврата и состояний выдач. | JSON | `id`, `reader_id`, `book_title`, `due_date`, `status` |
| Читатели | `/api/readers`, `/api/readers/{id}`, `/api/readers/{id}/borrows` | GET, POST, PUT, PATCH, DELETE | Учёт читателей и их билетов, просмотр выдач читателя. | JSON | `id`, `name`, `card_number` |
| Книги | `/api/books`, `/api/books/{id}` | GET, POST, PUT, PATCH, DELETE | Ведение каталога книг. | JSON | `id`, `title`, `author`, `year`, `genre` |

Приложение разработано на основе лабораторной работы №6 с использованием [стартового шаблона](https://github.com/vasilevIT/isit-labs/tree/main/labs_src/lab7/starter). Выдача связана с читателем через `reader_id`. Название книги хранится в поле `book_title`.

## 3. Обзор API

В адресах таблицы `{resource}` означает `borrows`, `readers` или `books`.

| Метод | Адрес | Действие | Код |
|---|---|---|---|
| GET | `/api/{resource}` | Получить список. Для выдач доступны фильтры `status` и `reader_id`. | 200 |
| GET | `/api/{resource}/{id}` | Получить запись по номеру. | 200 |
| POST | `/api/{resource}` | Создать запись. В `Location` возвращается её адрес. | 201 |
| PUT, PATCH | `/api/{resource}/{id}` | Изменить присланные поля записи. | 200 |
| DELETE | `/api/{resource}/{id}` | Удалить запись. | 204 |
| GET | `/api/readers/{id}/borrows` | Получить выдачи читателя. | 200 |

Состояния выдачи сохранены из лабораторной №6: `issued` («На руках»), `overdue` («Просрочена») и `returned` («Возвращена»). При попытке удалить читателя с выдачами сервер возвращает 409. Если адрес есть, но метод для него не зарегистрирован, API возвращает 405 с заголовком `Allow`.

## 4. Примеры запросов и ответов

Для запросов с телом используется заголовок `Content-Type: application/json`. В примерах изменения и удаления используется номер выдачи, полученный при создании.

| Запрос | Тело запроса | Ответ |
|---|---|---|
| `GET /api/borrows?status=returned&reader_id=2` | | `200 OK`, `[]` |
| `GET /api/borrows/3` | | `200 OK`, `{"id":3,"reader_id":3,"book_title":"Мастер и Маргарита","due_date":"2026-10-15","status":"returned"}` |
| `POST /api/borrows` | `{"reader_id":1,"book_title":"Белый клык","due_date":"2027-01-20"}` | `201 Created`, `Location: /api/borrows/8`, `{"id":8,"reader_id":1,"book_title":"Белый клык","due_date":"2027-01-20","status":"issued"}` |
| `PUT /api/borrows/8` | `{"reader_id":2,"book_title":"Белый клык","due_date":"2027-01-25","status":"issued"}` | `200 OK`, `{"id":8,"reader_id":2,"book_title":"Белый клык","due_date":"2027-01-25","status":"issued"}` |
| `PATCH /api/borrows/8` | `{"status":"returned"}` | `200 OK`, `{"id":8,"reader_id":2,"book_title":"Белый клык","due_date":"2027-01-25","status":"returned"}` |
| `DELETE /api/borrows/8` | | `204 No Content`, пустое тело |

Параметры, полные ответы и примеры ошибок приведены в [описании API](docs/api.md). Проверки запросов и скриншоты собраны в [результатах тестирования](docs/testing.md).

## Вывод

Через REST API можно работать с выдачами, читателями и книгами. Сервер проверяет данные и сохраняет связь выдач с читателями.
