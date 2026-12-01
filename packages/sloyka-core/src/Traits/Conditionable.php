<?php

declare(strict_types=1);

namespace Sloyka\Core\Traits;

/*
 * Условно выполняет callback, не меняя объект в fluent-цепочке.
 */
trait Conditionable
{
    /**
     * @template T
     *
     * @param T $value
     * @param callable(static, T): mixed $callback
     * @param (callable(static, T): mixed)|null $default
     */
    public function when(mixed $value, callable $callback, ?callable $default = null): static
    {
        if ($value) {
            $callback($this, $value);
        } elseif ($default !== null) {
            $default($this, $value);
        }

        return $this;
    }

    /**
     * @template T
     *
     * @param T $value
     * @param callable(static, T): mixed $callback
     * @param (callable(static, T): mixed)|null $default
     */
    public function unless(mixed $value, callable $callback, ?callable $default = null): static
    {
        if (!$value) {
            $callback($this, $value);
        } elseif ($default !== null) {
            $default($this, $value);
        }

        return $this;
    }
}
