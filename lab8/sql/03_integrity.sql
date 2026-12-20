-- Первые восемь команд должны завершиться ошибкой. Запускать в psql без ON_ERROR_STOP.
\echo 1. Несуществующий читатель
INSERT INTO borrows (reader_id, book_id, due_date) VALUES (999, 1, '2027-01-20');

\echo 2. Недопустимое состояние
INSERT INTO borrows (reader_id, book_id, due_date, status) VALUES (1, 1, '2027-01-20', 'lost');

\echo 3. Не указан срок возврата
INSERT INTO borrows (reader_id, book_id) VALUES (1, 1);

\echo 4. Повтор номера билета
INSERT INTO readers (name, card_number) VALUES ('Петров Иван', '001');

\echo 5. Второй профиль читателя
INSERT INTO reader_profiles (reader_id, email) VALUES (1, 'other@example.org');

\echo 6. Повтор пары книга и автор
INSERT INTO book_authors (book_id, author_id) VALUES (1, 1);

\echo 7. Удаление читателя с выдачами
DELETE FROM readers WHERE id = 1;

\echo 8. Удаление книги с выдачами
DELETE FROM books WHERE id = 2;

\echo 9. Каскадное удаление напоминаний
BEGIN;
SELECT count(*) AS reminders_before FROM reminders WHERE borrow_id = 2;
DELETE FROM borrows WHERE id = 2;
SELECT count(*) AS reminders_after FROM reminders WHERE borrow_id = 2;
ROLLBACK;
SELECT count(*) AS reminders_restored FROM reminders WHERE borrow_id = 2;
