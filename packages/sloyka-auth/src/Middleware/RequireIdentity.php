<?php

declare(strict_types=1);

namespace Sloyka\Auth\Middleware;

use Sloyka\Auth\Auth;
use Sloyka\Auth\AuthConfig;
use Sloyka\Http\Middleware\MiddlewareContract;
use Sloyka\Http\Transport\RequestTransport;
use Sloyka\Routing\Routes\RouteRegistry;
use Sloyka\Routing\Url\UrlGenerator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * Явная защита маршрута; redirect только к настроенному именованному GET.
 */
final readonly class RequireIdentity implements MiddlewareContract
{
    public function __construct(
        private Auth $auth,
        private AuthConfig $config,
        private RequestTransport $transport,
        private RouteRegistry $routes,
        private UrlGenerator $urls,
    ) {
    }

    /**
     * @param \Closure(Request): Response $next
     */
    public function handle(Request $request, \Closure $next): Response
    {
        if ($this->auth->user($request) !== null) {
            return $next($request);
        }

        $original = $this->transport->original($request);
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($original->getPreferredFormat('html') === 'json') {
            return new JsonResponse(['message' => 'Unauthenticated'], 401, $headers);
        }
        if ($this->config->loginRoute === null) {
            return new Response('Unauthorized', 401, $headers);
        }

        $route = $this->routes->get($this->config->loginRoute);
        if ($route->method !== 'GET' || $request->attributes->get('_route') === $route->name) {
            throw new \LogicException('Login route must be an unprotected GET route.');
        }
        $url = $this->urls->generate($route->name, request: $original);
        if (
            !str_starts_with($url, '/')
            || str_starts_with($url, '//')
            || str_contains($url, '\\')
            || preg_match('/[\x00-\x20\x7f]/', $url) !== 0
        ) {
            throw new \LogicException('Unsafe login redirect.');
        }

        return new RedirectResponse($url, $original->isMethodSafe() ? 302 : 303, $headers);
    }
}
