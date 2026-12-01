<?php

declare(strict_types=1);

use App\Http\Controllers\AuthController;
use App\Http\Controllers\TasksController;
use Sloyka\Auth\Middleware\RequireIdentity;
use Sloyka\Routing\Router;

return static function (Router $router): void {
    $router->get('/login', [AuthController::class, 'loginPage'])->name('login');
    $router->post('/login', [AuthController::class, 'login'])->name('login.submit');
    $router->post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware(RequireIdentity::class);
    $router->get('/tasks', [TasksController::class, 'index'])->name('tasks.index')->middleware(RequireIdentity::class);
    $router->get('/tasks/{id}', [TasksController::class, 'show'])->where('id', '[1-9][0-9]*')->name('tasks.show')->middleware(RequireIdentity::class);
    $router->post('/tasks', [TasksController::class, 'create'])->name('tasks.store')->middleware(RequireIdentity::class);
    $router->post('/tasks/{id}/complete', [TasksController::class, 'complete'])->where('id', '[1-9][0-9]*')->name('tasks.complete')->middleware(RequireIdentity::class);
};
