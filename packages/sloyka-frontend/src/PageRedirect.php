<?php

declare(strict_types=1);

namespace Sloyka\Frontend;

use Sloyka\Routing\RouteRegistry;
use Sloyka\Routing\UrlGenerator;
use Symfony\Component\HttpFoundation\RedirectResponse;

/*
 * Только явный named same-origin redirect, после мутации всегда 303.
 */
final readonly class PageRedirect
{
    public function __construct(private UrlGenerator $urls, private RouteRegistry $routes)
    {
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function toRoute(string $name, array $parameters = []): RedirectResponse
    {
        if ($this->routes->get($name)->method !== 'GET') {
            throw new \LogicException('Page redirect requires a GET route.');
        }
        $url = $this->urls->generate($name, $parameters);
        if (
            !str_starts_with($url, '/')
            || str_starts_with($url, '//')
            || str_contains($url, '#')
            || preg_match('/[\\\\\x00-\x20\x7f]/', $url) === 1
        ) {
            throw new \LogicException('Unsafe page redirect.');
        }
        return new RedirectResponse($url, 303, ['Cache-Control' => 'private, no-store']);
    }
}
