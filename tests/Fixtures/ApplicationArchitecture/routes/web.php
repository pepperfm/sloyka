<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use Framework\Frontend\Page;
use Framework\Frontend\PageResult;
use Framework\Routing\Router;

return static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index'])->name('home');
    $router->get('/dashboard/{name}', [HomeController::class, 'show'])->where('name', '[A-Za-z0-9_-]+')->name('dashboard');
    $router->get('/unknown', static fn (): PageResult => Page::render('Unknown'))->name('unknown');
    $router->get('/mismatch', static fn (): PageResult => Page::render('Dashboard'))->name('mismatch');
};
