<?php

declare(strict_types=1);

use Example\Tasks\TaskApplication;

$storage = getenv('TASKS_SESSION_DIR');
$dev = getenv('TASKS_VITE_ORIGIN');

return TaskApplication::configure(
    __DIR__,
    $storage === false ? null : $storage,
    $dev === false ? null : $dev,
)->build();
