-- =====================================================================
-- Лабораторная работа №8. Часть 5. Анализ и оптимизация SQL-запросов
-- Запуск в psql:  \i /sql/06_optimization.sql   (после 05_test_data.sql)
--
-- Для каждого частого запроса:
--   1) EXPLAIN ANALYZE без индекса  — смотрим план и время;
--   2) создаём индекс;
--   3) EXPLAIN ANALYZE с индексом   — сравниваем.
-- EXPLAIN ANALYZE действительно выполняет запрос и показывает фактическое время (Execution Time).
-- Время зависит от компьютера: важно не само число, а во сколько раз оно изменилось.
-- Запишите «до» и «после» каждого запроса в таблицу для README.
-- =====================================================================

-- Начинаем «с чистого листа»: удаляем индексы, если скрипт уже запускали.
-- Когда будете добавлять свои индексы, допишите их имена в этот список.
DROP INDEX IF EXISTS idx_tasks_project_id;
DROP INDEX IF EXISTS idx_tasks_assignee_status, idx_tasks_status_due, idx_comments_task;
ANALYZE tasks;
ANALYZE comments;

\echo 'Индексы до оптимизации (только первичные ключи и UNIQUE):'
SELECT tablename, indexname FROM pg_indexes
WHERE tablename IN ('tasks', 'comments') ORDER BY tablename, indexname;


-- ---------------------------------------------------------------------
-- Запрос 1. Задачи проекта (GET /api/projects/{id}/tasks) — ГОТОВО, образец
-- ---------------------------------------------------------------------
\echo '=== Запрос 1. Задачи проекта: до ==='
EXPLAIN ANALYZE
SELECT id, title, status, due_date FROM tasks WHERE project_id = 500 ORDER BY id;
-- В плане: Parallel Seq Scan on tasks — перебор всей таблицы; Rows Removed by Filter — сколько строк прочитано зря.

-- PostgreSQL НЕ создаёт индекс для внешнего ключа автоматически (только для PRIMARY KEY и UNIQUE)
CREATE INDEX idx_tasks_project_id ON tasks (project_id);

\echo '=== Запрос 1. Задачи проекта: после индекса ==='
EXPLAIN ANALYZE
SELECT id, title, status, due_date FROM tasks WHERE project_id = 500 ORDER BY id;
-- В плане: Bitmap Index Scan on idx_tasks_project_id — строки найдены по индексу. Execution Time в десятки раз меньше.


\echo Задачи исполнителя до индекса
EXPLAIN ANALYZE
SELECT id,title,priority,due_date FROM tasks WHERE assignee_id=42 AND status='in_progress' ORDER BY due_date;

CREATE INDEX idx_tasks_assignee_status ON tasks(assignee_id,status);

\echo Задачи исполнителя после индекса
EXPLAIN ANALYZE
SELECT id,title,priority,due_date FROM tasks WHERE assignee_id=42 AND status='in_progress' ORDER BY due_date;

\echo Новые задачи до индекса
EXPLAIN ANALYZE
SELECT id,title,due_date FROM tasks WHERE status='new' ORDER BY due_date LIMIT 20;

CREATE INDEX idx_tasks_status_due ON tasks(status,due_date);

\echo Новые задачи после индекса
EXPLAIN ANALYZE
SELECT id,title,due_date FROM tasks WHERE status='new' ORDER BY due_date LIMIT 20;

\echo Комментарии до индекса
EXPLAIN ANALYZE
SELECT c.body,u.name FROM comments c JOIN users u ON u.id=c.author_id WHERE c.task_id=2 ORDER BY c.created_at;

CREATE INDEX idx_comments_task ON comments(task_id);

\echo Комментарии после индекса
EXPLAIN ANALYZE
SELECT c.body,u.name FROM comments c JOIN users u ON u.id=c.author_id WHERE c.task_id=2 ORDER BY c.created_at;

EXPLAIN ANALYZE SELECT count(*) FROM tasks WHERE status='done';
EXPLAIN ANALYZE SELECT id,title FROM tasks WHERE title ILIKE '%задача №4999%';
-- Цена индексов: место на диске (ГОТОВО)
-- ---------------------------------------------------------------------
\echo '=== Размер индексов ==='
SELECT indexrelname AS index_name,
       pg_size_pretty(pg_relation_size(indexrelid)) AS size
FROM pg_stat_user_indexes
WHERE relname IN ('tasks', 'comments')
ORDER BY pg_relation_size(indexrelid) DESC;
