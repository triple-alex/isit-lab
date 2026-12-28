-- Дополнительные записи только для проверки времени выполнения запросов.
SELECT setseed(0.42);

INSERT INTO readers (name, card_number)
SELECT 'Читатель ' || i, 'T' || i FROM generate_series(1, 1000) AS i;

INSERT INTO books (title, year, genre)
SELECT 'Книга ' || i, 2000 + i % 25, 'Роман' FROM generate_series(1, 500) AS i;

INSERT INTO authors (name) VALUES ('Учебный автор');
INSERT INTO book_authors (book_id, author_id)
SELECT id, (SELECT id FROM authors WHERE name = 'Учебный автор')
FROM books WHERE title LIKE 'Книга %';

WITH r AS (SELECT array_agg(id ORDER BY id) AS ids FROM readers),
     k AS (SELECT array_agg(id ORDER BY id) AS ids FROM books)
INSERT INTO borrows (reader_id, book_id, due_date, status)
SELECT r.ids[1 + floor(random() * cardinality(r.ids))::integer],
       k.ids[1 + floor(random() * cardinality(k.ids))::integer],
       CURRENT_DATE + CASE WHEN value >= 0.7 AND value < 0.9 THEN 7 ELSE -7 END,
       CASE WHEN value < 0.7 THEN 'returned'
            WHEN value < 0.9 THEN 'issued'
            ELSE 'overdue' END
FROM (SELECT random() AS value FROM generate_series(1, 200000)) AS sample, r, k;

ANALYZE readers;
ANALYZE books;
ANALYZE borrows;

SELECT count(*) AS total_borrows FROM borrows;
