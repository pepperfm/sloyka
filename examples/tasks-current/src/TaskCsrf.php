<?php

declare(strict_types=1);

namespace Example\Tasks;

use Sloyka\Http\Middleware\MiddlewareContract;
use Sloyka\Session\Csrf\CsrfTokens;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class TaskCsrf implements MiddlewareContract
{
    public const string ACTION = 'tasks.mutations';

    public function __construct(private CsrfTokens $csrf)
    {
    }

    public function handle(Request $request, \Closure $next): Response
    {
        return $this->csrf->protect($request, $next, self::ACTION);
    }
}
