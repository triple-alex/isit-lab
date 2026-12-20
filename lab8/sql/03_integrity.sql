-- =====================================================================
-- Лабораторная работа №8. Часть 3. Проверка ссылочной целостности и ограничений
-- Каждый запрос ниже НАРУШАЕТ правило, и база должна его отклонить с ошибкой (ERROR).
-- Ошибка здесь — это успех: значит, ограничение работает.
-- Запуск в psql:  \i /sql/03_integrity.sql   (после 02_seed.sql)
-- \echo просто печатает строку, чтобы в выводе было видно, какая проверка идёт.
-- =====================================================================

-- ГОТОВО (образец)
\echo '--- 1. Задача в несуществующем проекте (FOREIGN KEY) ---'
INSERT INTO tasks (project_id, title) VALUES (99, 'Задача без проекта');
-- ожидаемый ответ: ERROR: ... violates foreign key constraint "tasks_project_id_fkey"

-- ГОТОВО (образец)
\echo '--- 2. Неизвестный статус задачи (CHECK) ---'
INSERT INTO tasks (project_id, title, status) VALUES (1, 'Проверить статус', 'finished');
-- ожидаемый ответ: ERROR: ... violates check constraint "tasks_status_check"


\echo 3. Короткое название
INSERT INTO tasks(project_id,title) VALUES (1,'Да');
\echo 4. Нет названия
INSERT INTO tasks(project_id,title) VALUES (1,NULL);
\echo 5. Повтор почты
INSERT INTO users(name,email) VALUES ('Анна','anna@example.com');
\echo 6. Второй профиль
INSERT INTO user_profiles(user_id) VALUES (1);
\echo 7. Повтор тега
INSERT INTO task_tags VALUES (1,1);
\echo 8. Проект с задачами
DELETE FROM projects WHERE id=1;
\echo 9. Руководитель проекта
DELETE FROM users WHERE id=1;

BEGIN;
SELECT count(*) AS comments_before FROM comments WHERE task_id=1;
DELETE FROM tasks WHERE id=1;
SELECT count(*) AS comments_after FROM comments WHERE task_id=1;
ROLLBACK;

BEGIN;
DELETE FROM users WHERE id=4;
SELECT id,title,assignee_id FROM tasks WHERE id IN (4,5);
ROLLBACK;
SELECT count(*) FROM tasks;
