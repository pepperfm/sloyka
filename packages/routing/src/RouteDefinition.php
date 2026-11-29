<?php

declare(strict_types=1);

namespace Framework\Routing;

use Closure;

/** Неизменяемое объявление маршрута, без разрешения обработчика. */
final readonly class RouteDefinition
{
    /**
     * @internal
     * @param Closure|array{string, string} $handler
     * @param array<string, string> $constraints
     * @param list<Closure|string> $middleware
     */
    public function __construct(
        public string $method,
        public string $path,
        public string $name,
        public Closure|array $handler,
        public array $constraints,
        public array $middleware,
    ) {
    }
}
