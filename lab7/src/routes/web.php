<?php
// routes/web.php — таблица маршрутов приложения: «какой адрес — какой контроллер и метод».
// Переменная $router создаётся в public/index.php.

use App\Controllers\HomeController;
use App\Controllers\ReaderController;
use App\Controllers\Api\BookApiController;
use App\Controllers\Api\BorrowApiController;
use App\Controllers\Api\ReaderApiController;
use App\Controllers\BorrowController;

$router->get('/', [HomeController::class, 'index']);
$router->get('/borrows', [BorrowController::class, 'index']);
$router->get('/borrows/create', [BorrowController::class, 'create']);
$router->get('/borrows/{id}', [BorrowController::class, 'show']);
$router->post('/borrows', [BorrowController::class, 'store']);
$router->get('/readers', [ReaderController::class, 'index']);
$router->get('/readers/{id}', [ReaderController::class, 'show']);

$router->get('/api/borrows', [BorrowApiController::class, 'index']);
$router->post('/api/borrows', [BorrowApiController::class, 'store']);
$router->get('/api/borrows/{id}', [BorrowApiController::class, 'show']);
$router->put('/api/borrows/{id}', [BorrowApiController::class, 'update']);
$router->patch('/api/borrows/{id}', [BorrowApiController::class, 'update']);
$router->delete('/api/borrows/{id}', [BorrowApiController::class, 'destroy']);

$router->get('/api/readers', [ReaderApiController::class, 'index']);
$router->post('/api/readers', [ReaderApiController::class, 'store']);
$router->get('/api/readers/{id}', [ReaderApiController::class, 'show']);
$router->put('/api/readers/{id}', [ReaderApiController::class, 'update']);
$router->patch('/api/readers/{id}', [ReaderApiController::class, 'update']);
$router->delete('/api/readers/{id}', [ReaderApiController::class, 'destroy']);
$router->get('/api/readers/{id}/borrows', [ReaderApiController::class, 'borrows']);

$router->get('/api/books', [BookApiController::class, 'index']);
$router->post('/api/books', [BookApiController::class, 'store']);
$router->get('/api/books/{id}', [BookApiController::class, 'show']);
$router->put('/api/books/{id}', [BookApiController::class, 'update']);
$router->patch('/api/books/{id}', [BookApiController::class, 'update']);
$router->delete('/api/books/{id}', [BookApiController::class, 'destroy']);
