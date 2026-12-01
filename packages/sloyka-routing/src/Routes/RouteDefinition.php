<?php

declare(strict_types=1);

namespace Sloyka\Routing\Routes;

/*
 * Неизменяемое объявление маршрута, без разрешения обработчика.
 */
final readonly class RouteDefinition
{
    /**
     * @internal
     *
     * @param array{string, string}|\Closure $handler
     * @param array<string, string> $constraints
     * @param list<\Closure|string> $middleware
     */
    public function __construct(
        public string $method,
        public string $path,
        public string $name,
        public array|\Closure $handler,
        public array $constraints,
        public array $middleware,
    ) {
    }
}
