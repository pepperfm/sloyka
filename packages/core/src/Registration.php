<?php

declare(strict_types=1);

namespace Framework\Core;

use Closure;
use LogicException;

/** Ограниченный writer, действующий только внутри Module::register(). */
final class Registration
{
    /**
     * @internal
     * @param Closure(string, mixed, ?string): void $write
     * @param Closure(string, array<array-key, mixed>): void $writeMetadata
     */
    public function __construct(
        private ?Closure $write,
        private ?Closure $writeMetadata,
    ) {
    }

    public function define(string $id, mixed $definition): void
    {
        ($this->write ?? throw new LogicException('Registration is closed.'))($id, $definition, null);
    }

    public function override(string $id, string $expectedOwner, mixed $definition): void
    {
        ($this->write ?? throw new LogicException('Registration is closed.'))($id, $definition, $expectedOwner);
    }

    /** @param array<array-key, mixed> $value */
    public function metadata(string $key, array $value): void
    {
        ($this->writeMetadata ?? throw new LogicException('Registration is closed.'))($key, $value);
    }

    /** @internal */
    public function close(): void
    {
        $this->write = null;
        $this->writeMetadata = null;
    }

    private function __clone()
    {
    }
}
