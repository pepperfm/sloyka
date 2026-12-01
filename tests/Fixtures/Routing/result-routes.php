<?php

declare(strict_types=1);

use Framework\Routing\Router;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

return static function (Router $router): void {
    $router->get('/page', static fn (): string => 'page')->name('page');
    $router->get('/unknown', static fn (): int => 42)->name('unknown');
    $router->get('/fail', static fn (): string => 'fail')->name('fail');
    $router->get('/raw', static fn (): Response => new Response('raw', headers: ['X-Raw' => 'yes']))->name('raw');
    $router->get('/json', static fn (): JsonResponse => new JsonResponse(['raw' => true]))->name('json');
    $router->post('/redirect', static fn (): RedirectResponse => new RedirectResponse('/raw', 303))->name('redirect');
    $router->get('/short', static fn (): string => 'fail')->name('short')->middleware(static fn (Request $request, \Closure $next): Response => new Response('short', 202));
};
