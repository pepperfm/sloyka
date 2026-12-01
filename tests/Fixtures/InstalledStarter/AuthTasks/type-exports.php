<?php

declare(strict_types=1);

use App\DTO\LoginProps;
use App\DTO\TaskData;
use App\DTO\TasksProps;
use Sloyka\Types\Exports\ExportSelection;

return new ExportSelection(
    types: [
        ['class' => LoginProps::class, 'name' => 'LoginProps'],
        ['class' => TaskData::class, 'name' => 'TaskData'],
        ['class' => TasksProps::class, 'name' => 'TasksProps'],
    ],
    routes: ['login', 'login.submit', 'logout', 'tasks.index', 'tasks.show', 'tasks.store', 'tasks.complete'],
    pages: [
        ['component' => 'Login', 'csrf' => false],
        ['component' => 'Tasks', 'csrf' => false],
    ],
);
