<?php

declare(strict_types=1);

namespace Framework\Routing;

use Closure;
use InvalidArgumentException;
use LogicException;

/** Декларативный API: GET включает HEAD fallback; POST отдельно. */
final class Router
{
    /** @var list<RouteBuilder> */
    private array $routes = [];
    private bool $frozen = false;

    /** @param Closure|array{string, string} $handler */
    public function get(string $path, Closure|array $handler): RouteBuilder
    {
        return $this->add('GET', $path, $handler);
    }

    /** @param Closure|array{string, string} $handler */
    public function post(string $path, Closure|array $handler): RouteBuilder
    {
        return $this->add('POST', $path, $handler);
    }

    /** @param Closure|array{string, string} $handler */
    private function add(string $method, string $path, Closure|array $handler): RouteBuilder
    {
        if ($this->frozen) {
            throw new LogicException('Route declarations are frozen.');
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
     * @return array{string, string}
     */
    private static function validateHandler(array $handler): array
    {
        if (array_keys($handler) !== [0, 1]
            || !is_string($handler[0])
            || !is_string($handler[1])
            || preg_match('/^(?:\\\\)?[a-zA-Z_][a-zA-Z0-9_]*(?:\\\\[a-zA-Z_][a-zA-Z0-9_]*)*$/D', $handler[0]) !== 1
            || preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $handler[1]) !== 1
            || str_starts_with($handler[1], '__')
        ) {
            throw new InvalidArgumentException('Invalid controller metadata.');
        }

        return [$handler[0], $handler[1]];
    }

    /** @internal */
    public function freeze(): RouteRegistry
    {
        if ($this->frozen) {
            throw new LogicException('Route declarations are frozen.');
        }
        $this->frozen = true;
        try {
            return new RouteRegistry(array_map(static fn (RouteBuilder $route): RouteDefinition => $route->freeze(), $this->routes));
        } finally {
            $this->close();
        }
    }

    /** @internal */
    public function close(): void
    {
        $this->frozen = true;
        foreach ($this->routes as $route) {
            $route->close();
        }
    }

    private function __clone()
    {
    }
}
