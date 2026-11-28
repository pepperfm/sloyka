<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Di;

final readonly class FixtureConfig
{
    public function __construct(public string $prefix) {}
}
