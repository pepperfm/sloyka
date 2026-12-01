<?php

declare(strict_types=1);

namespace Sloyka\Core;

/*
 * Явное представление объекта в виде массива.
 */
interface Arrayable
{
    /**
     * @phpstan-return array<array-key, mixed>
     */
    public function toArray(): array;
}
