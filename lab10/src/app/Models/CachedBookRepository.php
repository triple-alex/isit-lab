<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

final class CachedBookRepository extends BookRepository
{
    public function all(): array
    {
        return Cache::remember('books:all', 300, fn() => parent::all());
    }

    public function saveBook(array $data, ?int $id = null): array
    {
        $result = parent::saveBook($data, $id);
        if ($result) {
            Cache::forget('books:all');
            Cache::bump('borrows:version');
        }
        return $result;
    }

    public function delete(int $id): bool
    {
        $result = parent::delete($id);
        if ($result) {
            Cache::forget('books:all');
        }
        return $result;
    }
}
