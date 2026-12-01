<?php

declare(strict_types=1);

namespace Sloyka\Core\Traits;

/*
 * Создаёт экземпляр с аргументами его конструктора.
 */
trait Makeable
{
    public static function make(mixed ...$args): static
    {
        /* Аргументы намеренно определяются конструктором конкретного класса. */
        return new static(...$args); // @phpstan-ignore new.static
    }
}
