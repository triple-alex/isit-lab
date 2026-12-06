<?php
// app/Controllers/ReaderController.php — список читателей и выдачи читателя.

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ReaderRepository;
use App\Models\BorrowRepository;

final class ReaderController
{
    // GET /readers
    public function index(): void
    {
        $readers = (new ReaderRepository())->all();
        view('readers/index', ['title' => 'Читатели', 'readers' => $readers]);
    }

    // GET /readers/2
    public function show(string $id): void
    {
        $readerId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $reader = $readerId === false ? null : (new ReaderRepository())->find($readerId);
        if ($reader === null) {
            notFound();
        }

        view('readers/show', [
            'title' => $reader['name'],
            'reader' => $reader,
            'borrows' => (new BorrowRepository())->byReader($reader['id']),
        ]);
    }
}
