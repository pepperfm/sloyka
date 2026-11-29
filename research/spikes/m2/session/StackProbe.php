<?php

declare(strict_types=1);

use Framework\Http\Middleware;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/** Проверка границы нативного kernel, не production middleware. */
final readonly class StackProbe implements Middleware
{
    public function __construct(private RequestStack $stack)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->stack->getCurrentRequest() !== null || !$request->hasSession()) {
            throw new LogicException('Expected an empty native stack and an explicit request session');
        }
        $session = $request->getSession();
        if (!$session->isStarted()) {
            throw new LogicException('Expected an active session outside native kernel');
        }

        try {
            return $next($request);
        } finally {
            if ($this->stack->getCurrentRequest() !== null) {
                throw new LogicException('Native request stack leaked');
            }
        }
    }

    public static function assertInside(Request $request, RequestStack $stack): void
    {
        if ($stack->getCurrentRequest() !== $request || $stack->getSession() !== $request->getSession()) {
            throw new LogicException('Expected the same request session inside native kernel');
        }
    }
}
