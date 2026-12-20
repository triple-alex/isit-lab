<?php
// routes/web.php — таблица маршрутов приложения: «какой адрес — какой контроллер и метод».
// Переменная $router создаётся в public/index.php.

use App\Controllers\HomeController;
use App\Controllers\ReaderController;
use App\Controllers\BorrowController;

$router->get('/', [HomeController::class, 'index']);
$router->get('/borrows', [BorrowController::class, 'index']);
$router->get('/borrows/create', [BorrowController::class, 'create']);
$router->get('/borrows/{id}', [BorrowController::class, 'show']);
$router->post('/borrows', [BorrowController::class, 'store']);
$router->get('/readers', [ReaderController::class, 'index']);
$router->get('/readers/{id}', [ReaderController::class, 'show']);
