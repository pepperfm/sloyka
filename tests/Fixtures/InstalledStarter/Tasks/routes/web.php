<?php

declare(strict_types=1);

use App\TaskController;
use App\TaskCsrf;
use App\TaskId;
use Framework\Frontend\Page;
use Framework\Frontend\PageResult;
use Framework\Routing\Router;

return static function (Router $router): void {
    $router->get('/', static fn (): PageResult => Page::render('Welcome'))->name('home');
    $router->get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    $router->get('/tasks/{id}', [TaskController::class, 'show'])->where('id', '[1-9][0-9]*')->name('tasks.show')->middleware(TaskId::class);
    $router->post('/tasks/{id}/complete', [TaskController::class, 'complete'])->where('id', '[1-9][0-9]*')->name('tasks.complete')->middleware(TaskId::class, TaskCsrf::class);
    $router->post('/tasks', [TaskController::class, 'create'])->name('tasks.store')->middleware(TaskCsrf::class);
};
