<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Di;

final readonly class CycleA
{
    public function __construct(public CycleB $dependency) {}
}
