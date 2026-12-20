# Проверка REST API

Запросы выполнены на встроенном сервере PHP 8.6.0. Основные операции и ошибки показаны в Postman.

## Операции с ресурсами

| Ресурс | Запрос | Ожидалось | Получено | Результат |
|---|---|---|---|---|
| `borrows` | `GET /api/borrows` | 200 | 200 | Массив из семи записей. |
| `borrows` | `POST /api/borrows` | 201 | 201 | Запись №8, `Location: /api/borrows/8`. |
| `borrows` | `GET /api/borrows/8` | 200 | 200 | Ответ совпал с созданной записью. |
| `borrows` | `PUT /api/borrows/8` | 200 | 200 | Переданные поля обновились. |
| `borrows` | `PATCH /api/borrows/8` | 200 | 200 | Состояние при создании `issued`, после PATCH `returned`. PUT изменил читателя и срок возврата. |
| `borrows` | `DELETE /api/borrows/8` | 204 | 204 | Пустое тело ответа. |
| `borrows` | `GET /api/borrows/8` | 404 | 404 | После удаления запись отсутствует. |
| `readers` | `GET /api/readers` | 200 | 200 | Массив из трёх записей. |
| `readers` | `POST /api/readers` | 201 | 201 | Запись №4, `Location: /api/readers/4`. |
| `readers` | `GET /api/readers/4` | 200 | 200 | Ответ совпал с созданной записью. |
| `readers` | `PUT /api/readers/4` | 200 | 200 | Переданные поля обновились. |
| `readers` | `PATCH /api/readers/4` | 200 | 200 | Имя и номер билета изменены через PUT, номер билета отдельно изменён через PATCH. |
| `readers` | `DELETE /api/readers/4` | 204 | 204 | Пустое тело ответа. |
| `readers` | `GET /api/readers/4` | 404 | 404 | После удаления запись отсутствует. |
| `books` | `GET /api/books` | 200 | 200 | Массив из пяти записей. |
| `books` | `POST /api/books` | 201 | 201 | Запись №6, `Location: /api/books/6`. |
| `books` | `GET /api/books/6` | 200 | 200 | Ответ совпал с созданной записью. |
| `books` | `PUT /api/books/6` | 200 | 200 | Переданные поля обновились. |
| `books` | `PATCH /api/books/6` | 200 | 200 | Через PUT и PATCH изменён жанр, остальные данные книги сохранились. |
| `books` | `DELETE /api/books/6` | 204 | 204 | Пустое тело ответа. |
| `books` | `GET /api/books/6` | 404 | 404 | После удаления запись отсутствует. |

## Фильтры и ошибки

| Запрос | Ожидалось | Получено | Результат |
|---|---|---|---|
| `GET /api/readers/2/borrows` | 200 | 200 | Выдачи №2, №5 и №7. |
| `GET /api/readers/999/borrows` | 404 | 404 | Читатель не найден. |
| `GET /api/borrows?status=overdue` | 200 | 200 | Выдачи №2 и №5. |
| `GET /api/borrows?reader_id=2` | 200 | 200 | Выдачи №2, №5 и №7. |
| `GET /api/borrows?status=overdue&reader_id=2` | 200 | 200 | Оба фильтра применены, выдачи №2 и №5. |
| `GET /api/borrows?status=returned&reader_id=2` | 200 | 200 | Пустой массив. |
| `GET /api/borrows?reader_id=2x` | 422 | 422 | Ошибка поля `reader_id`. |
| `POST /api/borrows` | 400 | 400 | Некорректный JSON. |
| `POST /api/books` | 400 | 400 | Вместо JSON-объекта передан массив. |
| `GET /api/missing` | 404 | 404 | Маршрут не найден. |
| `GET /api/borrows/1abc` | 404 | 404 | Номер не совпал с записью №1. |
| `DELETE /api/borrows` | 405 | 405 | `Allow: GET, POST`. |
| `POST /api/books/1` | 405 | 405 | `Allow: GET, PUT, PATCH, DELETE`. |
| `DELETE /api/readers/1` | 409 | 409 | Читатель с выдачами сохранён. |
| `POST /api/borrows` | 422 | 422 | Ошибки читателя, названия, даты и состояния. |
| `POST /api/readers` | 422 | 422 | Ошибки имени и номера читательского билета. |
| `POST /api/books` | 422 | 422 | Ошибки названия, автора, года и жанра. |

Главная страница, список и карточка выдачи, HTML-форма и страницы читателей вернули 200. После отправки HTML-формы сервер вернул 302, а созданная выдача открылась через API с кодом 200.

## Скриншоты Postman

| Запрос | Снимок |
|---|---|
| `GET /api/borrows?status=overdue&reader_id=2` | [Список с двумя фильтрами (200)](../images/01-list.png) |
| `GET /api/borrows/3` | [Выдача по номеру (200)](../images/02-get.png) |
| `POST /api/borrows` | [Создание (201)](../images/03-post.png) |
| `PUT /api/borrows/8` | [Изменение через PUT (200)](../images/04-put.png) |
| `PATCH /api/borrows/8` | [Изменение через PATCH (200)](../images/05-patch.png) |
| `DELETE /api/borrows/8` | [Удаление (204)](../images/06-delete.png) |
| `GET /api/readers/1/borrows` | [Выдачи читателя (200)](../images/07-nested.png) |
| `POST /api/borrows` | [Некорректный JSON (400)](../images/08-error-400.png) |
| `GET /api/borrows/999` | [Выдача отсутствует (404)](../images/09-error-404.png) |
| `DELETE /api/borrows` | [Недопустимый метод (405)](../images/10-error-405.png) |
| `DELETE /api/readers/1` | [Читатель с выдачами (409)](../images/11-error-409.png) |
| `POST /api/borrows` | [Ошибки полей (422)](../images/12-error-422.png) |
