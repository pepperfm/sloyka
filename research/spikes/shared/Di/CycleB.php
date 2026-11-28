<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Di;

final readonly class CycleB
{
    public function __construct(public CycleA $dependency) {}
}
