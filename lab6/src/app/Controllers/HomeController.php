<?php
// app/Controllers/HomeController.php — контроллер главной страницы.

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ReaderRepository;
use App\Models\BorrowRepository;

final class HomeController
{
    // GET /
    public function index(): void
    {
        $borrows = (new BorrowRepository())->all();
        $readers = (new ReaderRepository())->all();
        $byStatus = array_fill_keys(array_keys(config('borrow_statuses')), 0);
        foreach ($borrows as $borrow) {
            $byStatus[$borrow['status']]++;
        }

        view('home', [
            'title' => 'Главная',
            'total' => count($borrows),
            'byStatus' => $byStatus,
            'readersCount' => count($readers),
        ]);
    }
}
