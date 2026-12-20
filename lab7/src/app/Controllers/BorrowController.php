<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\BorrowRepository;
use App\Models\ReaderRepository;

final class BorrowController
{
    private BorrowRepository $borrows;
    private ReaderRepository $readers;

    public function __construct()
    {
        $this->borrows = new BorrowRepository();
        $this->readers = new ReaderRepository();
    }

    public function index(): void
    {
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $borrows = $this->borrows->all();
        if ($status !== '') {
            $borrows = array_values(array_filter($borrows, fn(array $borrow): bool => $borrow['status'] === $status));
        }

        view('borrows/index', [
            'title' => 'Выдачи',
            'borrows' => $borrows,
            'status' => $status,
            'readerNames' => array_column($this->readers->all(), 'name', 'id'),
        ]);
    }

    public function show(string $id): void
    {
        $borrowId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $borrow = $borrowId === false ? null : $this->borrows->find($borrowId);
        if ($borrow === null) {
            notFound();
        }

        view('borrows/show', [
            'title' => $borrow['book_title'],
            'borrow' => $borrow,
            'reader' => $this->readers->find($borrow['reader_id']),
        ]);
    }

    public function create(): void
    {
        view('borrows/create', [
            'title' => 'Оформление выдачи',
            'readers' => $this->readers->all(),
            'errors' => [],
            'old' => [],
        ]);
    }

    public function store(): void
    {
        $bookTitle = trim(is_string($_POST['book_title'] ?? null) ? $_POST['book_title'] : '');
        $readerValue = is_string($_POST['reader_id'] ?? null) ? $_POST['reader_id'] : '';
        $readerId = filter_var($readerValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $dueDate = is_string($_POST['due_date'] ?? null) ? $_POST['due_date'] : '';

        $errors = [];
        if (mb_strlen($bookTitle) < 3) {
            $errors['book_title'] = 'Введите название книги (не менее трёх символов).';
        } elseif (!mb_check_encoding($bookTitle, 'UTF-8')) {
            $errors['book_title'] = 'Проверьте название книги.';
        }
        if ($readerId === false || $this->readers->find($readerId) === null) {
            $errors['reader_id'] = 'Выберите читателя из списка.';
        }
        if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $dueDate, $date) ||
            !checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            $errors['due_date'] = 'Укажите корректную дату возврата.';
        }

        if ($errors) {
            http_response_code(422);
            view('borrows/create', [
                'title' => 'Оформление выдачи',
                'readers' => $this->readers->all(),
                'errors' => $errors,
                'old' => ['book_title' => $bookTitle, 'reader_id' => $readerId, 'due_date' => $dueDate],
            ]);
            return;
        }

        $this->borrows->add([
            'reader_id' => $readerId,
            'book_title' => $bookTitle,
            'due_date' => $dueDate,
            'status' => 'issued',
        ]);
        redirect('/borrows');
    }
}
