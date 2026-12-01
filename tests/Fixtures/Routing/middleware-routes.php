<?php

declare(strict_types=1);

use Framework\Routing\Router;
use Framework\Tests\Contract\Http\PipelineController;
use Framework\Tests\Contract\Http\RouteTraceMiddleware;
use Framework\Tests\Contract\Http\LateMiddleware;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

return static function (Router $router): void {
    $router->get('/ok/{id}', [PipelineController::class, 'show'])
        ->name('ok')
        ->middleware(RouteTraceMiddleware::class);
    $router->get('/short', [PipelineController::class, 'show'])
        ->name('short')
        ->middleware(static fn (Request $request, \Closure $next): Response => new Response('Forbidden', 403), LateMiddleware::class);
    $router->get('/error', [PipelineController::class, 'fail'])
        ->name('error')
        ->middleware(RouteTraceMiddleware::class);
    $router->get('/spoof/{id}', [PipelineController::class, 'show'])->name('spoof')
        ->middleware(static function (Request $request, \Closure $next): Response {
            $request->attributes->set('_controller', static fn (): Response => new Response('spoof'));
            $request->attributes->set('_route_params', ['id' => '999']);
            $request->attributes->set('id', '888');

            return $next($request);
        });
    $router->get('/input/{id}', [PipelineController::class, 'show'])->name('input')->middleware(RouteTraceMiddleware::class);
    $router->get('/http-exception', static function (): Response {
        throw new \Symfony\Component\HttpKernel\Exception\HttpException(418, 'private detail', headers: ['X-Private' => 'secret']);
    })->name('http.exception');
    $router->get('/stream', static function (\Framework\Tests\Contract\Http\PipelineTrace $trace): Response {
        return new \Symfony\Component\HttpFoundation\StreamedResponse(static function () use ($trace): void {
            $trace->events[] = 'stream.called';
        });
    })->name('stream');
    $router->get('/binary', static fn (): Response => new \Symfony\Component\HttpFoundation\BinaryFileResponse(__FILE__))->name('binary');
    $router->get('/route-error', [PipelineController::class, 'show'])
        ->name('route.error')
        ->middleware(static function (Request $request, \Closure $next): Response {
            throw new \RuntimeException('private route detail');
        });
};
