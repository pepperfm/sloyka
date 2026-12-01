<?php

declare(strict_types=1);

use Sloyka\Frontend\Page;
use Sloyka\Frontend\PageRedirect;
use Sloyka\Frontend\PageResult;
use Sloyka\Routing\Router;
use Sloyka\Tests\Fixtures\Frontend\ExampleProps;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;

return static function (Router $router): void {
    $router->get('/tasks', static fn (): PageResult => Page::render('Tasks/Index', new ExampleProps()))->name('tasks');
    $router->get('/show', static fn (): PageResult => Page::render('Tasks/Show'))->name('show');
    $router->get('/wrong', static fn (): PageResult => Page::render('Tasks/Index'))->name('wrong');
    $router->get('/unknown', static fn (): PageResult => Page::render('Unknown'))->name('unknown');
    $router->get('/bad', static fn (): PageResult => Page::render('Tasks/Show', ['bad' => INF]))->name('bad');
    $router->get('/json', static fn (): JsonResponse => new JsonResponse(['normal' => true]))->name('json');
    $router->post('/tasks', static fn (PageRedirect $redirect): RedirectResponse => $redirect->toRoute('tasks'))->name('create');
};
