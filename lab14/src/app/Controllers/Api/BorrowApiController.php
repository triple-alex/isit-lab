<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;

use App\Jobs\Jobs;
use App\Models\BorrowRepository;
use App\Models\CachedBorrowRepository;
use App\Models\ReaderRepository;
use App\Models\BookRepository;

final class BorrowApiController
{
    private BorrowRepository $borrows;

    public function __construct()
    {
        $this->borrows = new CachedBorrowRepository();
    }

    public function index(): void
    {
        $status = $_GET['status'] ?? '';
        $readerId = $_GET['reader_id'] ?? '';
        $errors = [];
        $text = $_GET['q'] ?? '';
        if (!is_string($text)) {
            $errors['q'] = 'Укажите строку поиска';
        }
        if (!is_string($status) || ($status !== '' && !in_array($status, ['issued', 'overdue', 'returned'], true))) {
            $errors['status'] = 'Неизвестное состояние';
        }
        if ($readerId !== '' && (!is_string($readerId) || api_id($readerId) === 0)) {
            $errors['reader_id'] = 'Укажите номер читателя';
        }
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        json_response($this->borrows->search($status, api_id($readerId), trim($text)));
    }

    public function show(string $id): void
    {
        $item = $this->borrows->find(api_id($id));
        if ($item === null) {
            json_error('Выдача не найдена', 404);
        }
        json_response($item);
    }

    public function store(): void
    {
        $data = json_input() + ['status' => 'issued'];
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $item = $this->borrows->add($this->clean($data));
        Jobs::dispatch('search_index', ['borrow_id' => $item['id']]);
        Events::change('borrow', 'created', $item);
        header('Location: /api/borrows/' . $item['id']);
        json_response($item, 201);
    }

    public function update(string $id): void
    {
        $item = $this->borrows->find(api_id($id));
        if ($item === null) {
            json_error('Выдача не найдена', 404);
        }

        $data = array_merge($item, json_input());
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }
        $updated = $this->borrows->update($item['id'], $this->clean($data));
        if ($updated['status'] !== $item['status']) {
            $jobId = Jobs::dispatch('notification', [
                'borrow_id' => $updated['id'],
                'title' => $updated['book_title'],
                'old_status' => $item['status'],
                'new_status' => $updated['status'],
                'actor_name' => current_user()['name'],
            ]);
            if ($jobId !== null) {
                header('X-Job-Id: ' . $jobId);
            }
        }
        if ($updated !== $item) {
            Jobs::dispatch('search_index', ['borrow_id' => $item['id']]);
        }
        Events::change('borrow', 'updated', $updated, $item);
        json_response($updated);
    }

    public function destroy(string $id): void
    {
        require_role('admin');
        $item = $this->borrows->find(api_id($id));
        if (!$this->borrows->delete(api_id($id))) {
            json_error('Выдача не найдена', 404);
        }
        Jobs::dispatch('search_index', ['borrow_id' => $item['id']]);
        Events::change('borrow', 'deleted', $item);
        no_content();
    }

    private function clean(array $data): array
    {
        return [
            'reader_id' => $data['reader_id'],
            'book_id' => $data['book_id'],
            'due_date' => $data['due_date'],
            'status' => $data['status'],
        ];
    }

    private function validate(array $data): array
    {
        $errors = [];
        if (!is_int($data['reader_id'] ?? null) || (new ReaderRepository())->find($data['reader_id']) === null) {
            $errors['reader_id'] = 'Выберите читателя из списка';
        }
        if (!is_int($data['book_id'] ?? null) || (new BookRepository())->find($data['book_id']) === null) {
            $errors['book_id'] = 'Выберите книгу из каталога';
        }
        $date = $data['due_date'] ?? null;
        if (!is_string($date) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $errors['due_date'] = 'Укажите корректную дату возврата';
        }
        if (!in_array($data['status'] ?? null, ['issued', 'overdue', 'returned'], true)) {
            $errors['status'] = 'Допустимые состояния: issued, overdue, returned';
        }
        return $errors;
    }
}
