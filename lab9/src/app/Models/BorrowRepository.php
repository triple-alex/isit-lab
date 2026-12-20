<?php

declare(strict_types=1);

namespace App\Models;

final class BorrowRepository extends PgRepository
{
    protected string $table = 'borrows';
    protected string $columns = 'id, reader_id, book_id, due_date, status,
        (SELECT name FROM readers WHERE id = borrows.reader_id) AS reader_name,
        (SELECT title FROM books WHERE id = borrows.book_id) AS book_title';

    public function byReader(int $id): array
    {
        return $this->search('', $id, '');
    }

    public function search(string $status, int $reader, string $text): array
    {
        $sql = 'SELECT b.*, r.name AS reader_name, k.title AS book_title
                FROM borrows b JOIN readers r ON r.id = b.reader_id
                JOIN books k ON k.id = b.book_id WHERE TRUE';
        $params = [];
        if ($status !== '') {
            $sql .= ' AND b.status = :status';
            $params['status'] = $status;
        }
        if ($reader) {
            $sql .= ' AND b.reader_id = :reader';
            $params['reader'] = $reader;
        }
        if ($text !== '') {
            $sql .= ' AND (k.title ILIKE :title OR r.name ILIKE :name)';
            $params['title'] = $params['name'] = '%' . $text . '%';
        }
        $stmt = $this->pdo()->prepare($sql . ' ORDER BY b.id DESC');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function hasBook(int $id): bool
    {
        $stmt = $this->pdo()->prepare('SELECT 1 FROM borrows WHERE book_id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return (bool) $stmt->fetchColumn();
    }
}
