<?php

declare(strict_types=1);

namespace App\Models;

final class BorrowRepository extends JsonRepository
{
    protected string $name = 'borrows';

    public function byReader(int $readerId): array
    {
        return array_values(array_filter(
            $this->all(),
            fn(array $borrow): bool => $borrow['reader_id'] === $readerId
        ));
    }
}
