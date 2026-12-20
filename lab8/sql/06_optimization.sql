DROP INDEX IF EXISTS idx_borrows_reader_status, idx_borrows_due, idx_borrows_book;
ANALYZE borrows;

\echo 1. Просроченные выдачи читателя до индекса
EXPLAIN ANALYZE
SELECT id, book_id, due_date FROM borrows
WHERE reader_id = 2 AND status = 'overdue';

CREATE INDEX idx_borrows_reader_status ON borrows (reader_id, status);

\echo 1. Просроченные выдачи читателя после индекса
EXPLAIN ANALYZE
SELECT id, book_id, due_date FROM borrows
WHERE reader_id = 2 AND status = 'overdue';

\echo 2. Ближайшие сроки возврата до индекса
EXPLAIN ANALYZE
SELECT id, reader_id, book_id, due_date FROM borrows
WHERE status = 'issued' ORDER BY due_date, id LIMIT 20;

CREATE INDEX idx_borrows_due ON borrows (status, due_date, id);

\echo 2. Ближайшие сроки возврата после индекса
EXPLAIN ANALYZE
SELECT id, reader_id, book_id, due_date FROM borrows
WHERE status = 'issued' ORDER BY due_date, id LIMIT 20;

\echo 3. История выдач книги до индекса
EXPLAIN ANALYZE
SELECT id, reader_id, due_date, status FROM borrows
WHERE book_id = 5;

CREATE INDEX idx_borrows_book ON borrows (book_id);

\echo 3. История выдач книги после индекса
EXPLAIN ANALYZE
SELECT id, reader_id, due_date, status FROM borrows
WHERE book_id = 5;
