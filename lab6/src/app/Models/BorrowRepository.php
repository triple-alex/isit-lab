<?php
// app/Models/BorrowRepository.php — модель: единственное место, которое знает, как хранятся выдачи.
// Сейчас выдачи лежат в файле storage/borrows.json. В следующих работах файл заменит база данных,
// а контроллеры и шаблоны при этом менять не придётся: они работают только с методами этого класса.

declare(strict_types=1);

namespace App\Models;

use RuntimeException;

final class BorrowRepository
{
    private string $file;

    public function __construct()
    {
        $this->file = BASE_PATH . '/storage/borrows.json';
    }

    // Все выдачи (массив ассоциативных массивов)
    public function all(): array
    {
        $file = fopen($this->file, 'rb');
        if ($file === false) {
            throw new RuntimeException('Не удалось открыть список выдач.');
        }

        try {
            if (!flock($file, LOCK_SH)) {
                throw new RuntimeException('Не удалось заблокировать список выдач для чтения.');
            }
            return json_decode(stream_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        } finally {
            fclose($file);
        }
    }

    // Выдача по номеру или null, если такой нет
    public function find(int $id): ?array
    {
        foreach ($this->all() as $borrow) {
            if ($borrow['id'] === $id) {
                return $borrow;
            }
        }
        return null;
    }

    // Выдачи одного читателя
    public function byReader(int $readerId): array
    {
        return array_values(array_filter(
            $this->all(),
            fn(array $borrow): bool => $borrow['reader_id'] === $readerId
        ));
    }

    // Добавляет выдачу, присваивает ей новый номер и сохраняет файл. Возвращает созданную выдачу.
    public function add(array $data): array
    {
        $file = fopen($this->file, 'r+b');
        if ($file === false) {
            throw new RuntimeException('Не удалось открыть список выдач.');
        }

        try {
            // Блокировка охватывает и чтение, и выдачу нового номера, и запись.
            if (!flock($file, LOCK_EX)) {
                throw new RuntimeException('Не удалось заблокировать список выдач для записи.');
            }
            $borrows = json_decode(stream_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $ids = array_column($borrows, 'id');
            $borrow = ['id' => ($ids ? max($ids) : 0) + 1] + $data;
            $borrows[] = $borrow;

            $json = json_encode($borrows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
            $length = strlen($json);
            if (!rewind($file) || fwrite($file, $json) !== $length || !ftruncate($file, $length) || !fflush($file)) {
                throw new RuntimeException('Не удалось сохранить выдачу.');
            }
            return $borrow;
        } finally {
            fclose($file);
        }
    }
}
