<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;
use App\Models\ReportRequestRepository;

final class ReportJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $id = (int) $payload['report_id'];
        $requests = new ReportRequestRepository();

        $report = $requests->find($id);
        if (!$report) {
            throw new \RuntimeException('Заявка не найдена');
        }
        if ($report['status'] === 'done') {
            return;
        }
        $requests->markProcessing($id);
        try {
            Jobs::pause(config('queue')['report_seconds']);
            $rows = Database::connection()->query(
                'SELECT b.id, r.name, k.title, b.due_date, b.status FROM borrows b
                 JOIN readers r ON r.id = b.reader_id JOIN books k ON k.id = b.book_id ORDER BY b.id'
            );
            $name = "report-$id.csv";
            $path = BASE_PATH . '/storage/reports/' . $name;
            $file = fopen($path . '.tmp', 'wb');
            if (!$file) {
                throw new \RuntimeException('Не удалось создать файл');
            }
            $count = 0;
            try {
                if (fwrite($file, "\xEF\xBB\xBF") !== 3 ||
                    !fputcsv($file, ['id', 'reader_name', 'book_title', 'due_date', 'status'], ';', '"', '')) {
                    throw new \RuntimeException('Ошибка записи заголовка');
                }
                foreach ($rows as $row) {
                    if (!fputcsv($file, $row, ';', '"', '')) {
                        throw new \RuntimeException('Ошибка записи выдачи');
                    }
                    $count++;
                }
            } finally {
                fclose($file);
            }
            if (!rename($path . '.tmp', $path)) {
                throw new \RuntimeException('Не удалось сохранить отчёт');
            }
            $requests->markDone($id, $name, $count);
        } catch (\Throwable $e) {
            if ($attempt >= config('queue')['max_attempts'] || str_starts_with($jobId, 'sync-')) {
                $requests->markFailed($id, $e->getMessage());
            }
            throw $e;
        }
    }
}
