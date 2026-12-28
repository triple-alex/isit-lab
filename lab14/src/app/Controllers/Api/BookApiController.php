<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;
use App\Jobs\Jobs;

use App\Models\BookRepository;
use App\Models\CachedBookRepository;
use App\Models\BorrowRepository;

final class BookApiController
{
    private BookRepository $books;

    public function __construct()
    {
        $this->books = new CachedBookRepository();
    }

    public function index(): void
    {
        json_response($this->books->all());
    }

    public function show(string $id): void
    {
        $item = $this->books->find(api_id($id));
        if ($item === null) {
            json_error('Книга не найдена', 404);
        }
        json_response($item);
    }

    public function store(): void
    {
        require_role('admin');
        $data = json_input();
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $item = $this->books->saveBook($this->clean($data));
        Events::change('book', 'created', $item);
        header('Location: /api/books/' . $item['id']);
        json_response($item, 201);
    }

    public function update(string $id): void
    {
        require_role('admin');
        $item = $this->books->find(api_id($id));
        if ($item === null) {
            json_error('Книга не найдена', 404);
        }

        $data = array_merge($item, json_input());
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }
        $updated = $this->books->saveBook($this->clean($data), $item['id']);
        Jobs::dispatch('search_index', ['book_id' => $updated['id']]);
        Events::change('book', 'updated', $updated, $item);
        json_response($updated);
    }

    public function destroy(string $id): void
    {
        require_role('admin');
        if ((new BorrowRepository())->hasBook(api_id($id))) {
            json_error('Нельзя удалить книгу, у которой есть выдачи', 409);
        }
        $item = $this->books->find(api_id($id));
        if (!$this->books->delete(api_id($id))) {
            json_error('Книга не найдена', 404);
        }
        Events::change('book', 'deleted', $item);
        no_content();
    }

    private function clean(array $data): array
    {
        return [
            'title' => trim($data['title']),
            'author' => trim($data['author']),
            'year' => $data['year'],
            'genre' => trim($data['genre']),
        ];
    }

    private function validate(array $data): array
    {
        $errors = [];
        foreach (['title' => 'название', 'author' => 'автора', 'genre' => 'жанр'] as $field => $label) {
            if (!is_string($data[$field] ?? null) || trim($data[$field]) === '') {
                $errors[$field] = 'Укажите ' . $label;
            } elseif (mb_strlen(trim($data[$field])) > ($field === 'title' ? 200 : 100)) {
                $errors[$field] = 'Слишком длинное значение';
            }
        }
        if (!is_int($data['year'] ?? null) || $data['year'] < 1 || $data['year'] > 9999) {
            $errors['year'] = 'Укажите год издания целым числом от 1 до 9999';
        }
        return $errors;
    }
}
