<?php

declare(strict_types=1);

use Example\Tasks\CreateTaskInput;
use Example\Tasks\TaskData;
use Framework\Types\ExportSelection;

// Literal pages остаются вне typed page map до Task 9.
return new ExportSelection(
    types: [
        ['class' => TaskData::class, 'name' => 'TaskData'],
        ['class' => CreateTaskInput::class, 'name' => 'CreateTaskWire'],
    ],
    routes: ['tasks.index', 'tasks.show', 'tasks.store'],
);
