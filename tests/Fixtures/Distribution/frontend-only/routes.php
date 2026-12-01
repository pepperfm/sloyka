<?php

declare(strict_types=1);

use Sloyka\Frontend\Page;
use Sloyka\Frontend\Pages\PageResult;
use Sloyka\Routing\Router;

return static function (Router $router): void {
    $router->get('/', static fn(): PageResult => Page::render('ReadOnly/Index', ['title' => 'Read-only']))->name('index');
};
