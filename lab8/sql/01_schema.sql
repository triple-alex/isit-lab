-- Повторный запуск удаляет учебные данные библиотеки.
DROP TABLE IF EXISTS reminders, borrows, book_authors, reader_profiles, authors, books, readers;

CREATE TABLE readers (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    card_number VARCHAR(20) NOT NULL UNIQUE
);

CREATE TABLE reader_profiles (
    reader_id INTEGER PRIMARY KEY REFERENCES readers(id) ON DELETE CASCADE,
    email VARCHAR(255) NOT NULL UNIQUE,
    phone VARCHAR(20)
);

CREATE TABLE books (
    id SERIAL PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    year INTEGER NOT NULL CHECK (year > 0),
    genre VARCHAR(100) NOT NULL
);

CREATE TABLE authors (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL
);

CREATE TABLE book_authors (
    book_id INTEGER REFERENCES books(id) ON DELETE CASCADE,
    author_id INTEGER REFERENCES authors(id) ON DELETE CASCADE,
    PRIMARY KEY (book_id, author_id)
);

CREATE TABLE borrows (
    id SERIAL PRIMARY KEY,
    reader_id INTEGER NOT NULL REFERENCES readers(id) ON DELETE RESTRICT,
    book_id INTEGER NOT NULL REFERENCES books(id) ON DELETE RESTRICT,
    due_date DATE NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'issued'
        CHECK (status IN ('issued', 'overdue', 'returned'))
);

CREATE TABLE reminders (
    id SERIAL PRIMARY KEY,
    borrow_id INTEGER NOT NULL REFERENCES borrows(id) ON DELETE CASCADE,
    sent_at TIMESTAMP NOT NULL DEFAULT NOW()
);
