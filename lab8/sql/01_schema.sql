-- =====================================================================
-- Лабораторная работа №8. Часть 1. Структура базы данных
-- Пример: «Система управления задачами команды»
-- Запуск в psql:  \i /sql/01_schema.sql
-- Скрипт можно выполнять повторно: сначала удаляются старые таблицы.
-- После каждого TODO запускайте скрипт заново и выполняйте «✔ Проверку».
-- =====================================================================

SET client_min_messages = warning;   -- не показывать сообщения «таблицы ещё нет»
DROP TABLE IF EXISTS task_tags, tags, comments, tasks, projects, user_profiles, users CASCADE;

-- ---------------------------------------------------------------------
-- Участники команды (ГОТОВО, образец)
-- SERIAL       — целое число, номер присваивается автоматически (1, 2, 3, ...)
-- PRIMARY KEY  — первичный ключ: уникальный и непустой номер строки
-- NOT NULL     — поле обязательно
-- UNIQUE       — значение не повторяется
-- DEFAULT      — значение по умолчанию, если его не указали
-- CHECK        — значение должно удовлетворять условию
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id          SERIAL PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    email       VARCHAR(255) NOT NULL UNIQUE,
    role        VARCHAR(20)  NOT NULL DEFAULT 'developer'
                CHECK (role IN ('manager', 'developer', 'tester')),
    created_at  TIMESTAMP    NOT NULL DEFAULT NOW()
);

CREATE TABLE user_profiles (
    user_id     INTEGER PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
    position    VARCHAR(100),
    phone       VARCHAR(20),
    telegram    VARCHAR(50) UNIQUE
);

CREATE TABLE projects (
    id          SERIAL PRIMARY KEY,
    title       VARCHAR(150) NOT NULL UNIQUE,
    description TEXT,
    owner_id    INTEGER      NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    created_at  TIMESTAMP    NOT NULL DEFAULT NOW()
);
CREATE TABLE tasks (
    id SERIAL PRIMARY KEY,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE RESTRICT,
    assignee_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    title VARCHAR(200) NOT NULL CHECK (char_length(title) >= 3),
    status VARCHAR(20) NOT NULL DEFAULT 'new' CHECK (status IN ('new','in_progress','done')),
    priority VARCHAR(10) NOT NULL DEFAULT 'medium' CHECK (priority IN ('low','medium','high')),
    due_date DATE,
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE comments (
    id SERIAL PRIMARY KEY,
    task_id INTEGER NOT NULL REFERENCES tasks(id) ON DELETE CASCADE,
    author_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    body TEXT NOT NULL CHECK (trim(body) <> ''),
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE tags (
    id SERIAL PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE task_tags (
    task_id     INTEGER NOT NULL REFERENCES tasks (id) ON DELETE CASCADE,
    tag_id      INTEGER NOT NULL REFERENCES tags (id)  ON DELETE CASCADE,
    PRIMARY KEY (task_id, tag_id)
);
