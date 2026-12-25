-- Временная выборка для измерений. После неё выполняется reset-db.php.
BEGIN;
DELETE FROM borrows;
SELECT setseed(0.13);

INSERT INTO authors (name) VALUES ('Владимир Лебедев'), ('Нина Крылова'), ('Илья Орлов');

WITH catalog AS (
    INSERT INTO books (title, year, genre)
    SELECT (ARRAY['Северный','Последний','Тихий','Забытый','Дальний','Старый','Ночной','Южный'])[1 + floor(random()*8)::int]
        || ' ' || (ARRAY['маяк','остров','город','берег','порт','парк','дом','мост','замок','сад'])[1 + floor(random()*10)::int]
        || '. ' || (ARRAY['Путешествие','Встреча','Письмо','История','Легенда','Дорога'])[1 + floor(random()*6)::int] || ' №' || n,
        1900 + n % 125, (ARRAY['Фантастика','Приключения','Роман','Повесть','Детектив'])[1 + n % 5]
    FROM generate_series(1, 20000) n
    RETURNING id
)
INSERT INTO book_authors (book_id, author_id)
SELECT id, 6 + id % 3 FROM catalog;

INSERT INTO borrows (book_id, reader_id, status, due_date)
SELECT 8 + floor(random()*20000)::int, 1 + n % 3,
       CASE WHEN n % 3 = 0 THEN 'returned' WHEN n % 3 = 1 THEN 'issued' ELSE 'overdue' END,
       current_date + (CASE WHEN n % 3 = 1 THEN 1 ELSE -1 END) * (1 + n % 30)
FROM generate_series(1, :count) n;
ANALYZE borrows;
ANALYZE books;
ANALYZE book_authors;
COMMIT;
