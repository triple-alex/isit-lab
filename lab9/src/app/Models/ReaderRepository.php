<?php

declare(strict_types=1);

namespace App\Models;

final class ReaderRepository extends PgRepository
{
    protected string $table = 'readers';
    protected string $columns = 'id, name, card_number';

    public function cardTaken(string $card, int $except): bool
    {
        $stmt = $this->pdo()->prepare('SELECT 1 FROM readers WHERE card_number = :card AND id <> :id');
        $stmt->execute(['card' => $card, 'id' => $except]);
        return (bool) $stmt->fetchColumn();
    }
}
