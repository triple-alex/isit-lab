\echo POST /api/borrows
INSERT INTO borrows (reader_id, book_id, due_date)
VALUES (1, 5, '2027-01-20')
RETURNING id AS borrow_id \gset

\echo GET /api/borrows/:borrow_id
SELECT * FROM borrows WHERE id = :borrow_id;

\echo PATCH /api/borrows/:borrow_id
UPDATE borrows SET status = 'returned' WHERE id = :borrow_id RETURNING *;

\echo DELETE /api/borrows/:borrow_id
SELECT * FROM borrows WHERE id = :borrow_id;
DELETE FROM borrows WHERE id = :borrow_id RETURNING id;
SELECT count(*) AS rows_left FROM borrows WHERE id = :borrow_id;

\echo GET /api/borrows?status=overdue&reader_id=2
SELECT b.id, r.name, k.title AS book_title, b.due_date, b.status
FROM borrows b
JOIN readers r ON r.id = b.reader_id
JOIN books k ON k.id = b.book_id
WHERE b.status = 'overdue' AND b.reader_id = 2
ORDER BY b.due_date;

\echo GET /api/readers/1/borrows
SELECT b.id, k.title AS book_title, b.due_date, b.status
FROM borrows b JOIN books k ON k.id = b.book_id
WHERE b.reader_id = 1
ORDER BY b.id;

\echo Книги Александра Пушкина
SELECT a.name, k.title, k.year
FROM authors a
JOIN book_authors ba ON ba.author_id = a.id
JOIN books k ON k.id = ba.book_id
WHERE a.id = 2
ORDER BY k.year;

\echo Количество выдач по читателям
SELECT r.name, count(b.id) AS total,
       count(b.id) FILTER (WHERE b.status <> 'returned') AS not_returned
FROM readers r LEFT JOIN borrows b ON b.reader_id = r.id
GROUP BY r.id, r.name
ORDER BY r.id;
