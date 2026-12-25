<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;

use App\Models\ReaderRepository;
use App\Models\CachedReaderRepository;
use App\Models\BorrowRepository;
use App\Models\CachedBorrowRepository;

final class ReaderApiController
{
    private ReaderRepository $readers;

    public function __construct()
    {
        $this->readers = new CachedReaderRepository();
    }

    public function index(): void
    {
        json_response($this->readers->all());
    }

    public function show(string $id): void
    {
        $item = $this->readers->find(api_id($id));
        if ($item === null) {
            json_error('Читатель не найден', 404);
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

        $item = $this->readers->add($this->clean($data));
        Events::change('reader', 'created', $item);
        header('Location: /api/readers/' . $item['id']);
        json_response($item, 201);
    }

    public function update(string $id): void
    {
        require_role('admin');
        $item = $this->readers->find(api_id($id));
        if ($item === null) {
            json_error('Читатель не найден', 404);
        }

        $data = array_merge($item, json_input());
        $errors = $this->validate($data, $item['id']);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }
        $updated = $this->readers->update($item['id'], $this->clean($data));
        Events::change('reader', 'updated', $updated, $item);
        json_response($updated);
    }

    public function destroy(string $id): void
    {
        require_role('admin');
        if ((new BorrowRepository())->byReader(api_id($id))) {
            json_error('Нельзя удалить читателя, у которого есть выдачи', 409);
        }
        $item = $this->readers->find(api_id($id));
        if (!$this->readers->delete(api_id($id))) {
            json_error('Читатель не найден', 404);
        }
        Events::change('reader', 'deleted', $item);
        no_content();
    }

    public function borrows(string $id): void
    {
        $readerId = api_id($id);
        if ($this->readers->find($readerId) === null) {
            json_error('Читатель не найден', 404);
        }
        json_response((new CachedBorrowRepository())->byReader($readerId));
    }

    private function clean(array $data): array
    {
        return [
            'name' => trim($data['name']),
            'card_number' => trim($data['card_number']),
        ];
    }

    private function validate(array $data, int $id = 0): array
    {
        $errors = [];
        if (!is_string($data['name'] ?? null) || mb_strlen(trim($data['name'])) < 2) {
            $errors['name'] = 'Имя должно содержать не менее двух символов';
        }
        if (!is_string($data['card_number'] ?? null) || trim($data['card_number']) === '') {
            $errors['card_number'] = 'Укажите номер читательского билета';
        }
        if (!isset($errors['name']) && mb_strlen(trim($data['name'])) > 100) {
            $errors['name'] = 'Имя должно содержать не более 100 символов';
        }
        if (!isset($errors['card_number']) && mb_strlen(trim($data['card_number'])) > 20) {
            $errors['card_number'] = 'Номер билета должен содержать не более 20 символов';
        }
        if (!$errors && $this->readers->cardTaken(trim($data['card_number']), $id)) {
            $errors['card_number'] = 'Такой номер билета уже есть';
        }
        return $errors;
    }
}
