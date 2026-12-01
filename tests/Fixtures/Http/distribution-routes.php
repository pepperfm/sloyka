<?php

declare(strict_types=1);

use Framework\Routing\Router;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

return static function (Router $router): void {
    $router->get('/number/{id}', static fn (int $id): Response => new Response((string) $id))->name('number');
    $router->get('/short', static function (): Response {
        throw new \RuntimeException('Short circuit failed');
    })->name('short')->middleware(static fn (Request $request, \Closure $next): Response => new Response('Forbidden', 403, ['X-Short' => 'yes']));
    $router->get('/failure', static function (): Response {
        throw new \RuntimeException('private handler failure marker');
    })->name('failure');
    $router->post('/create', static fn (): Response => new Response('created', 201))->name('create');
};
