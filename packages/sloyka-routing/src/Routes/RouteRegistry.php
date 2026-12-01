<?php

declare(strict_types=1);

namespace Sloyka\Routing\Routes;

/*
 * Единственный замороженный источник маршрутов, в порядке декларации.
 */
final readonly class RouteRegistry
{
    /**
     * @var array<string, RouteDefinition>
     */
    private array $named;

    /**
     * @param list<RouteDefinition> $routes
     */
    public function __construct(public array $routes)
    {
        $named = [];
        $paths = [];
        foreach ($routes as $route) {
            self::validate($route);
            $key = $route->method . ' ' . $route->path;
            if (isset($named[$route->name]) || isset($paths[$key])) {
                throw new \InvalidArgumentException("Duplicate route: $route->name ($key)");
            }
            $named[$route->name] = $route;
            $paths[$key] = true;
        }
        $this->named = $named;
    }

    public function get(string $name): RouteDefinition
    {
        return $this->named[$name] ?? throw new \InvalidArgumentException("Unknown route: $name");
    }

    private static function validate(RouteDefinition $route): void
    {
        if (
            !in_array($route->method, ['GET', 'POST'], true)
            || !str_starts_with($route->path, '/')
            || str_contains($route->path, '//')
        ) {
            throw new \InvalidArgumentException("Invalid route path or method: $route->path");
        }
        $parameters = [];
        foreach (explode('/', $route->path) as $segment) {
            if (str_contains($segment, '{') || str_contains($segment, '}')) {
                if (
                    preg_match('/^\{([a-zA-Z][a-zA-Z0-9_]*)\}$/D', $segment, $match) !== 1
                    || isset($parameters[$match[1]])
                ) {
                    throw new \InvalidArgumentException("Invalid or repeated route parameter: $route->path");
                }
                $parameters[$match[1]] = true;
            } elseif ($segment !== '' && preg_match('/^[^\x00-\x20\x7f?#\\\{}]+$/D', $segment) !== 1) {
                throw new \InvalidArgumentException("Invalid route path: $route->path");
            }
        }
        foreach ($route->constraints as $parameter => $pattern) {
            if (!isset($parameters[$parameter]) || $pattern === '') {
                throw new \InvalidArgumentException("Invalid constraint parameter: $parameter");
            }
        }
        /* Компиляция Symfony проверяет допустимость самого native маршрута. */
        $compiled = RouteCollectionFactory::route($route)->compile();
        if (@preg_match($compiled->getRegex(), '') === false) {
            throw new \InvalidArgumentException("Invalid route constraint: $route->name");
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function metadata(): array
    {
        return array_map(static fn(RouteDefinition $route): array => [
            'name' => $route->name,
            'method' => $route->method,
            'path' => $route->path,
            'handler' => $route->handler instanceof \Closure ? 'closure' : $route->handler,
            'constraints' => $route->constraints,
            'parameters' => RouteCollectionFactory::route($route)->compile()->getPathVariables(),
            'middleware' => array_map(static fn(\Closure|string $item): string => $item instanceof \Closure ? 'closure' : $item, $route->middleware),
        ], $this->routes);
    }
}
