<?php

declare(strict_types=1);

use Sloyka\Frontend\Page;
use Sloyka\Frontend\Pages\PageRedirect;
use Sloyka\Frontend\Pages\PageResult;
use Sloyka\Frontend\Pages\PageFlash;
use Sloyka\Frontend\Pages\PageNavigation;
use Sloyka\Routing\Router;
use Sloyka\Tests\Fixtures\Frontend\ExampleProps;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;

return static function (Router $router): void {
    $router->get('/tasks', static fn(): PageResult => Page::render('Tasks/Index', new ExampleProps()))->name('tasks');
    $router->get('/show', static fn(): PageResult => Page::render('Tasks/Show'))->name('show');
    $router->get('/wrong', static fn(): PageResult => Page::render('Tasks/Index'))->name('wrong');
    $router->get('/unknown', static fn(): PageResult => Page::render('Unknown'))->name('unknown');
    $router->get('/bad', static fn(): PageResult => Page::render('Tasks/Show', ['bad' => INF]))->name('bad');
    $router->get('/json', static fn(): JsonResponse => new JsonResponse(['normal' => true]))->name('json');
    $router->post('/tasks', static fn(PageRedirect $redirect): RedirectResponse => $redirect->toRoute('tasks'))->name('create');
    $router->post('/flash/back', static fn(): PageNavigation => page()->flash('message', 'Saved')->back('/tasks'))->name('flash.back');
    $router->post('/flash/to-route', static fn(): PageNavigation => toRoute('tasks')->flash('message', 'Saved'))->name('flash.route');
    $router->get('/flash/inline', static fn(): PageFlash => page('Tasks/Show')->flash('message', 'Inline'))->name('flash.inline');
    $router->post('/back', static fn(): PageNavigation => back('/tasks'))->name('back');
    $router->post('/flash/standalone', static function (): PageNavigation {
        flash(123);
        flash('message', 'Saved');

        return page()->back('/tasks');
    })->name('flash.standalone');
    $router->get('/flash/discard', static function (): JsonResponse {
        flash(456);

        return json(['ok' => true]);
    })->name('flash.discard');
};
