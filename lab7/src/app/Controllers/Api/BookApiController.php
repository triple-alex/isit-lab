<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\BookRepository;

final class BookApiController
{
    private BookRepository $books;

    public function __construct()
    {
        $this->books = new BookRepository();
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
        $data = json_input();
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $item = $this->books->add($this->clean($data));
        header('Location: /api/books/' . $item['id']);
        json_response($item, 201);
    }

    public function update(string $id): void
    {
        $item = $this->books->find(api_id($id));
        if ($item === null) {
            json_error('Книга не найдена', 404);
        }

        $data = array_merge($item, json_input());
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }
        json_response($this->books->update($item['id'], $this->clean($data)));
    }

    public function destroy(string $id): void
    {
        if (!$this->books->delete(api_id($id))) {
            json_error('Книга не найдена', 404);
        }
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
            }
        }
        if (!is_int($data['year'] ?? null) || $data['year'] < 1 || $data['year'] > 9999) {
            $errors['year'] = 'Укажите год издания целым числом от 1 до 9999';
        }
        return $errors;
    }
}
