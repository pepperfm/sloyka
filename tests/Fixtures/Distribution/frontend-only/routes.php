<?php

declare(strict_types=1);

use Framework\Frontend\Page;
use Framework\Frontend\PageResult;
use Framework\Routing\Router;

return static function (Router $router): void {
    $router->get('/', static fn (): PageResult => Page::render('ReadOnly/Index', ['title' => 'Read-only']))->name('index');
};
