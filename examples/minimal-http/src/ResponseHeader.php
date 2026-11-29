<?php

declare(strict_types=1);

namespace Example;

use Closure;
use Framework\Http\Middleware;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Изменяет уже полученный ответ контроллера. */
final class ResponseHeader implements Middleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Example', 'minimal-http');

        return $response;
    }
}
