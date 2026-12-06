<?php
// app/Models/ReaderRepository.php — модель читателей. Устроена так же, как BorrowRepository.

declare(strict_types=1);

namespace App\Models;

final class ReaderRepository
{
    private string $file;

    public function __construct()
    {
        $this->file = BASE_PATH . '/storage/readers.json';
    }

    public function all(): array
    {
        return json_decode(file_get_contents($this->file), true) ?? [];
    }

    public function find(int $id): ?array
    {
        foreach ($this->all() as $reader) {
            if ($reader['id'] === $id) {
                return $reader;
            }
        }
        return null;
    }
}
