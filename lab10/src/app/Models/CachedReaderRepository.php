<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

final class CachedReaderRepository extends ReaderRepository
{
    public function all(): array
    {
        return Cache::remember('readers:all', 300, fn() => parent::all());
    }

    public function add(array $data): array
    {
        $result = parent::add($data);
        if ($result) {
            Cache::forget('readers:all');
        }
        return $result;
    }

    public function update(int $id, array $data): ?array
    {
        $result = parent::update($id, $data);
        if ($result) {
            Cache::forget('readers:all');
            Cache::bump('borrows:version');
        }
        return $result;
    }

    public function delete(int $id): bool
    {
        $result = parent::delete($id);
        if ($result) {
            Cache::forget('readers:all');
        }
        return $result;
    }
}
