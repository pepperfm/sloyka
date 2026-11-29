<?php

declare(strict_types=1);

use Example\GreetingController;
use Example\ResponseHeader;
use Framework\Routing\Router;
use Symfony\Component\HttpFoundation\JsonResponse;

return static function (Router $router): void {
    $router->get('/health', static fn (): JsonResponse => new JsonResponse(['status' => 'ok']))
        ->name('health');

    $router->get('/hello/{name}', [GreetingController::class, 'show'])
        ->name('hello')
        ->middleware(ResponseHeader::class);
};
