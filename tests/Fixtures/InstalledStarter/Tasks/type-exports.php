<?php

declare(strict_types=1);

use App\CreateTaskInput;
use App\TaskData;
use App\IndexProps;
use App\ShowProps;
use Sloyka\Types\Exports\ExportSelection;

return new ExportSelection(
    types: [
        ['class' => IndexProps::class, 'name' => 'IndexProps'],
        ['class' => ShowProps::class, 'name' => 'ShowProps'],
        ['class' => TaskData::class, 'name' => 'TaskData'],
        ['class' => CreateTaskInput::class, 'name' => 'CreateTaskWire'],
    ],
    routes: ['tasks.index', 'tasks.show', 'tasks.store', 'tasks.complete'],
    pages: [
        ['component' => 'Tasks/Index', 'csrf' => true],
        ['component' => 'Tasks/Show', 'csrf' => true],
    ],
);
