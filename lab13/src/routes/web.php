<?php

use App\Controllers\Api\AuthController;
use App\Controllers\Api\SearchApiController;
use App\Controllers\Api\EventApiController;
use App\Controllers\Api\DebugController;
use App\Controllers\Api\ReportApiController;
use App\Controllers\Api\NotificationApiController;
use App\Controllers\HomeController;
use App\Controllers\Api\BookApiController;
use App\Controllers\Api\BorrowApiController;
use App\Controllers\Api\ReaderApiController;

$router->get('/', [HomeController::class, 'index']);
$router->post('/api/auth/login', [AuthController::class, 'login']);
$router->get('/api/auth/me', [AuthController::class, 'me']);
$router->post('/api/auth/logout', [AuthController::class, 'logout']);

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

$router->post('/api/reports', [ReportApiController::class, 'create']);                  // заказать отчёт (строится в фоне, ответ 202)
$router->get('/api/reports/{id}', [ReportApiController::class, 'show']);                // состояние заявки на отчёт
$router->get('/api/reports/{id}/download', [ReportApiController::class, 'download']);   // скачать готовый файл
$router->get('/api/notifications', [NotificationApiController::class, 'index']);        // уведомления вошедшего участника

$router->get('/api/search', [SearchApiController::class, 'index']);
$router->get('/api/events', [EventApiController::class, 'index']);
$router->get('/api/debug/error', [DebugController::class, 'error']);
