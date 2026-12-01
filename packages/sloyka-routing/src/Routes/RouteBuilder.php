<?php

declare(strict_types=1);

namespace Sloyka\Routing\Routes;

/*
 * Fluent handle, действующий только до завершения деклараций.
 */
final class RouteBuilder
{
    private ?string $name = null;

    /**
     * @var array<string, string>
     */
    private array $constraints = [];

    /**
     * @var list<\Closure|string>
     */
    private array $middleware = [];

    private bool $frozen = false;

    /**
     * @param array{string, string}|\Closure $handler
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array|\Closure $handler,
    ) {
    }

    private function __clone()
    {
    }

    public function name(string $name): self
    {
        $this->ensureOpen();
        if ($this->name !== null || preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]*$/D', $name) !== 1) {
            throw new \InvalidArgumentException('Invalid or repeated route name.');
        }
        $this->name = $name;

        return $this;
    }

    public function where(string $parameter, string $pattern): self
    {
        $this->ensureOpen();
        if ($pattern === '' || isset($this->constraints[$parameter])) {
            throw new \InvalidArgumentException('Invalid or repeated route constraint.');
        }
        $this->constraints[$parameter] = $pattern;

        return $this;
    }

    public function middleware(\Closure|string ...$middleware): self
    {
        $this->ensureOpen();
        foreach ($middleware as $item) {
            if (is_string($item) && trim($item) === '') {
                throw new \InvalidArgumentException('Empty middleware class.');
            }
            $this->middleware[] = $item;
        }

        return $this;
    }

    /**
     * @internal
     */
    public function freeze(): RouteDefinition
    {
        $this->ensureOpen();
        $this->frozen = true;

        return new RouteDefinition(
            method: $this->method,
            path: $this->path,
            name: $this->name ?? throw new \InvalidArgumentException("Route name is required: $this->path"),
            handler: $this->handler,
            constraints: $this->constraints,
            middleware: $this->middleware,
        );
    }

    /**
     * @internal
     */
    public function close(): void
    {
        $this->frozen = true;
    }

    private function ensureOpen(): void
    {
        if ($this->frozen) {
            throw new \LogicException('Route declarations are frozen.');
        }
    }
}
