<?php

declare(strict_types=1);

namespace App\Models;

final class BookRepository extends PgRepository
{
    protected string $table = 'books';
    protected string $columns = "id, title, year, genre,
        (SELECT string_agg(a.name, ', ' ORDER BY a.id)
         FROM authors a JOIN book_authors ba ON ba.author_id = a.id
         WHERE ba.book_id = books.id) AS author";

    // В API у книги одно поле author, в базе авторы связаны с книгами по номерам.
    public function saveBook(array $data, ?int $id = null): array
    {
        $name = $data['author'];
        unset($data['author']);
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $book = $id === null ? $this->add($data) : $this->update($id, $data);
            $id = $book['id'];
            if ($book['author'] !== $name) {
                $stmt = $pdo->prepare('SELECT id FROM authors WHERE name = :name');
                $stmt->execute(['name' => $name]);
                $author = $stmt->fetchColumn();
                if (!$author) {
                    $stmt = $pdo->prepare('INSERT INTO authors (name) VALUES (:name) RETURNING id');
                    $stmt->execute(['name' => $name]);
                    $author = $stmt->fetchColumn();
                }
                $pdo->prepare('DELETE FROM book_authors WHERE book_id = ?')->execute([$id]);
                $pdo->prepare('INSERT INTO book_authors (book_id, author_id) VALUES (?, ?)')->execute([$id, $author]);
            }
            $result = $this->find($id);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
