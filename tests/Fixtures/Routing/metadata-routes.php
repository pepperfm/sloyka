<?php

declare(strict_types=1);

use Framework\Routing\Router;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

return static function (Router $router): void {
    $secret = 'captured-private-secret';
    $router->get('/report/{id}', ['NotLoaded\ReportController', 'show'])
        ->name('report.show')
        ->where('id', '[0-9]+')
        ->middleware('NotLoaded\FirstMiddleware', 'NotLoaded\SecondMiddleware');
    $router->post('/closure', static fn (): Response => new Response($secret))
        ->name('closure')
        ->middleware(static fn (Request $request, \Closure $next): Response => $next($request));
};
