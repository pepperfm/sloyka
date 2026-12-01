<?php

declare(strict_types=1);

namespace Sloyka\Routing;

use Sloyka\Routing\Routes\RouteBuilder;
use Sloyka\Routing\Routes\RouteDefinition;
use Sloyka\Routing\Routes\RouteRegistry;

/*
 * Декларативный API: GET включает HEAD fallback; POST отдельно.
 */
final class Router
{
    /**
     * @var list<RouteBuilder>
     */
    private array $routes = [];

    private bool $frozen = false;

    private function __clone()
    {
    }

    /**
     * @param array{string, string}|\Closure $handler
     */
    public function get(string $path, array|\Closure $handler): RouteBuilder
    {
        return $this->add('GET', $path, $handler);
    }

    /**
     * @param array{string, string}|\Closure $handler
     */
    public function post(string $path, array|\Closure $handler): RouteBuilder
    {
        return $this->add('POST', $path, $handler);
    }

    /**
     * @param array{string, string}|\Closure $handler
     */
    private function add(string $method, string $path, array|\Closure $handler): RouteBuilder
    {
        if ($this->frozen) {
            throw new \LogicException('Route declarations are frozen.');
        }
        if (is_array($handler)) {
            $handler = self::validateHandler($handler);
        }
        $route = new RouteBuilder($method, $path, $handler);
        $this->routes[] = $route;

        return $route;
    }

    /**
     * @param array<array-key, mixed> $handler
     *
     * @return array{string, string}
     */
    private static function validateHandler(array $handler): array
    {
        if (
            array_keys($handler) !== [0, 1]
            || !is_string($handler[0])
            || !is_string($handler[1])
            || preg_match('/^\x5c?[a-zA-Z_][a-zA-Z0-9_]*(?:\x5c[a-zA-Z_][a-zA-Z0-9_]*)*$/D', $handler[0]) !== 1
            || preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $handler[1]) !== 1
            || (str_starts_with($handler[1], '__') && $handler[1] !== '__invoke')
        ) {
            throw new \InvalidArgumentException('Invalid controller metadata.');
        }

        return [$handler[0], $handler[1]];
    }

    /**
     * @internal
     */
    public function freeze(): RouteRegistry
    {
        if ($this->frozen) {
            throw new \LogicException('Route declarations are frozen.');
        }
        $this->frozen = true;
        try {
            return new RouteRegistry(array_map(static fn(RouteBuilder $route): RouteDefinition => $route->freeze(), $this->routes));
        } finally {
            $this->close();
        }
    }

    /**
     * @internal
     */
    public function close(): void
    {
        $this->frozen = true;
        foreach ($this->routes as $route) {
            $route->close();
        }
    }
}
