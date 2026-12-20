-- =====================================================================
-- Лабораторная работа №8. Часть 4. CRUD-операции
-- Запуск в psql:  \i /sql/04_crud.sql   (после 02_seed.sql)
-- Рядом с каждым запросом указан адрес REST API из лабораторной работы №7,
-- который будет выполнять этот запрос, когда API подключится к базе.
-- =====================================================================

-- ---------------------------------------------------------------------
-- CREATE (INSERT) — ГОТОВО, образец
-- ---------------------------------------------------------------------
\echo '=== INSERT: создать задачу (POST /api/tasks) ==='
-- RETURNING возвращает созданную строку сразу, отдельный SELECT не нужен.
-- \gset сохраняет номер новой задачи в переменную psql :task_id — она нужна в запросах ниже.
INSERT INTO tasks (project_id, assignee_id, title, priority, due_date)
VALUES (1, 2, 'Подключить базу данных к API', 'high', '2026-11-15')
RETURNING id AS task_id \gset
SELECT id, project_id, assignee_id, title, status, priority, due_date
FROM tasks WHERE id = :task_id;

INSERT INTO task_tags (task_id, tag_id) VALUES (:task_id, 2), (:task_id, 4);
SELECT id, title, status, priority, due_date
FROM tasks
WHERE status = 'in_progress'
ORDER BY due_date;
SELECT * FROM tasks WHERE id=5;
SELECT t.id, t.title, p.title AS project, u.name AS assignee, t.status
FROM tasks t
JOIN projects p ON p.id = t.project_id
LEFT JOIN users u ON u.id = t.assignee_id
ORDER BY t.id;
SELECT id,title FROM tasks WHERE assignee_id IS NULL;
SELECT t.id, t.title, string_agg(g.name, ', ' ORDER BY g.name) AS tags
FROM tasks t
JOIN task_tags tt ON tt.task_id = t.id
JOIN tags g       ON g.id = tt.tag_id
GROUP BY t.id, t.title
ORDER BY t.id;

SELECT u.name, count(t.id) AS total, count(t.id) FILTER (WHERE t.status <> 'done') AS unfinished
FROM users u LEFT JOIN tasks t ON t.assignee_id=u.id
GROUP BY u.id,u.name;

SELECT * FROM tasks WHERE id=:task_id;
UPDATE tasks SET status = 'in_progress' WHERE id = :task_id RETURNING id, title, status;

SELECT * FROM tasks WHERE id=:task_id;
UPDATE tasks SET priority='medium',due_date=due_date+7 WHERE id=:task_id RETURNING *;
SELECT * FROM tasks WHERE id=:task_id;
DELETE FROM tasks WHERE id = :task_id RETURNING id, title;
SELECT COUNT(*) AS tags_left FROM task_tags WHERE task_id = :task_id;
DELETE FROM tasks WHERE id=:task_id;
