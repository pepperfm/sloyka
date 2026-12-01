<?php

declare(strict_types=1);

namespace Sloyka\Core\Composition;

/*
 * Ограниченный writer, действующий только внутри ModuleContract::register().
 */
final class Registration
{
    /**
     * @internal
     *
     * @param \Closure(string, mixed, ?string, bool): void $write
     * @param \Closure(string, array<array-key, mixed>): void $writeMetadata
     */
    public function __construct(
        private ?\Closure $write,
        private ?\Closure $writeMetadata,
    ) {
    }

    private function __clone()
    {
    }

    /*
     * Структурные декларации могут запретить последующий override.
     */
    public function define(string $id, mixed $definition, bool $overridable = true): void
    {
        ($this->write ?? throw new \LogicException('Registration is closed.'))($id, $definition, null, $overridable);
    }

    public function override(string $id, string $expectedOwner, mixed $definition): void
    {
        ($this->write ?? throw new \LogicException('Registration is closed.'))($id, $definition, $expectedOwner, true);
    }

    /**
     * @param array<array-key, mixed> $value
     */
    public function metadata(string $key, array $value): void
    {
        ($this->writeMetadata ?? throw new \LogicException('Registration is closed.'))($key, $value);
    }

    /**
     * @internal
     */
    public function close(): void
    {
        $this->write = null;
        $this->writeMetadata = null;
    }
}
