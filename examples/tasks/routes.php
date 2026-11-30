<?php

declare(strict_types=1);

use Example\Tasks\TaskController;
use Example\Tasks\TaskCsrf;
use Example\Tasks\TaskId;
use Framework\Routing\Router;

return static function (Router $router): void {
    $router->get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    $router->get('/tasks/{id}', [TaskController::class, 'show'])->where('id', '[1-9][0-9]*')->name('tasks.show')->middleware(TaskId::class);
    $router->post('/tasks/{id}/complete', [TaskController::class, 'complete'])->where('id', '[1-9][0-9]*')->name('tasks.complete')->middleware(TaskId::class, TaskCsrf::class);
    $router->post('/tasks', [TaskController::class, 'create'])->name('tasks.store')->middleware(TaskCsrf::class);
};
