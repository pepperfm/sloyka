<?php

declare(strict_types=1);

namespace Sloyka\Frontend\Pages;

use Sloyka\Routing\Routes\RouteRegistry;
use Sloyka\Routing\Url\UrlGenerator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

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
        return self::response($this->urls->generate($name, $parameters));
    }

    public function back(Request $request, string $fallback = '/'): RedirectResponse
    {
        if (!self::safePath($fallback)) {
            throw new \LogicException('Unsafe page redirect fallback.');
        }
        $referer = $request->headers->get('Referer') ?? '';
        $origin = $request->getSchemeAndHttpHost();
        if (str_starts_with($referer, "$origin/")) {
            $referer = substr($referer, strlen($origin));
        }

        return self::response(self::safePath($referer) ? $referer : $fallback);
    }

    private static function response(string $url): RedirectResponse
    {
        if (!self::safePath($url)) {
            throw new \LogicException('Unsafe page redirect.');
        }

        return new RedirectResponse($url, 303, ['Cache-Control' => 'private, no-store']);
    }

    private static function safePath(string $url): bool
    {
        return str_starts_with($url, '/')
            && !str_starts_with($url, '//')
            && !str_contains($url, '#')
            && preg_match('/[\\\\\x00-\x20\x7f]/', $url) === 0;
    }
}
