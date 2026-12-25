<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;

final class NotificationJob
{
    // $payload — данные задачи, $jobId — номер задачи в очереди, $attempt — номер попытки (1, 2, 3...).
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        Jobs::pause(config('queue')['notify_seconds']);          // «отправка письма» занимает время (ГОТОВО)

        $names = ['issued' => 'На руках', 'returned' => 'Возвращена', 'overdue' => 'Просрочена'];
        $message = sprintf('Выдача №%d «%s». %s → %s. Сотрудник: %s',
            $payload['borrow_id'], $payload['title'], $names[$payload['old_status']],
            $names[$payload['new_status']], $payload['actor_name']);
        $stmt = Database::connection()->prepare(
            "INSERT INTO notifications (job_id, user_id, borrow_id, message)
             SELECT :job, id, (SELECT id FROM borrows WHERE id = :borrow), :message
             FROM users WHERE role = 'admin'
             ON CONFLICT (job_id, user_id) DO NOTHING"
        );
        $stmt->execute(['job' => $jobId, 'borrow' => $payload['borrow_id'], 'message' => $message]);
    }
}
