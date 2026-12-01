<?php

declare(strict_types=1);

use App\DTO\LoginProps;
use App\DTO\TasksProps;
use Sloyka\Frontend\Pages\PageRegistry;

return static function (PageRegistry $pages): void {
    $pages->add('Login', LoginProps::class);
    $pages->add('Tasks', TasksProps::class);
};
