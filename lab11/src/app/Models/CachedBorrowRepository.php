<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

final class CachedBorrowRepository extends BorrowRepository
{
    public function find(int $id): ?array
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            return parent::find($id);
        }
        $key = 'borrows:item:v' . Cache::version('borrows:version') . ':' . $id;
        return Cache::remember($key, 60, fn() => parent::find($id));
    }

    public function search(string $status, int $reader, string $text): array
    {
        $params = md5(json_encode([$status, $reader, $text]));
        $key = 'borrows:list:v' . Cache::version('borrows:version') . ':' . $params;
        return Cache::remember($key, 30, fn() => parent::search($status, $reader, $text));
    }

    public function add(array $data): array
    {
        $result = parent::add($data);
        if ($result) {
            Cache::bump('borrows:version');
        }
        return $result;
    }

    public function update(int $id, array $data): ?array
    {
        $result = parent::update($id, $data);
        if ($result) {
            Cache::bump('borrows:version');
        }
        return $result;
    }

    public function delete(int $id): bool
    {
        $result = parent::delete($id);
        if ($result) {
            Cache::bump('borrows:version');
        }
        return $result;
    }
}
