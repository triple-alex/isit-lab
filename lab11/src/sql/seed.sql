INSERT INTO readers (name, card_number) VALUES
    ('Иванов Иван Иванович', '001'),
    ('Петров Пётр Петрович', '002'),
    ('Смирнова Анна Сергеевна', '003');

INSERT INTO reader_profiles (reader_id, email, phone) VALUES
    (1, 'ivanov@example.org', '+7 900 000-00-01'),
    (2, 'petrov@example.org', NULL),
    (3, 'smirnova@example.org', '+7 900 000-00-03');

INSERT INTO authors (name) VALUES
    ('Лев Толстой'), ('Александр Пушкин'), ('Михаил Булгаков'),
    ('Фёдор Достоевский'), ('Иван Тургенев');

-- В двух последних выдачах встречаются книги, которых ещё не было в каталоге.
INSERT INTO books (title, year, genre) VALUES
    ('Война и мир', 1869, 'Роман'),
    ('Капитанская дочка', 1836, 'Историческая проза'),
    ('Мастер и Маргарита', 1967, 'Роман'),
    ('Преступление и наказание', 1866, 'Роман'),
    ('Евгений Онегин', 1833, 'Роман в стихах'),
    ('Дубровский', 1841, 'Роман'),
    ('Отцы и дети', 1862, 'Роман');

INSERT INTO book_authors (book_id, author_id) VALUES
    (1, 1), (2, 2), (3, 3), (4, 4), (5, 2), (6, 2), (7, 5);

-- Сроки открытых выдач отсчитываются от дня загрузки данных.
INSERT INTO borrows (reader_id, book_id, due_date, status) VALUES
    (1, 1, CURRENT_DATE + 7, 'issued'),
    (2, 2, '2026-10-10', 'overdue'),
    (3, 3, '2026-10-15', 'returned'),
    (3, 4, CURRENT_DATE + 10, 'issued'),
    (2, 5, '2026-10-08', 'overdue'),
    (1, 6, '2026-10-16', 'returned'),
    (2, 7, CURRENT_DATE + 14, 'issued');

INSERT INTO reminders (borrow_id, sent_at) VALUES
    (2, '2026-10-09 09:00'), (2, '2026-10-11 09:00'), (5, '2026-10-09 09:00');

INSERT INTO users (name, email, role, password_hash) VALUES
    ('Вика', 'vika@example.com', 'admin', '$2y$12$uWieB6cdaKYXbdi/0fHnpe2928GsEHwRX7BZaQDd8zXOkLDa41Rjq'),
    ('Алексей', 'alexey@example.com', 'librarian', '$2y$12$NpcG.VmCSgysTPQN3opHvesHjFBJjH54Md6/C497Npoyc6lmTiaHC');
