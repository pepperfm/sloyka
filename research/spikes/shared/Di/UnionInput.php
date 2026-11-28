<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Di;

final readonly class UnionInput
{
    public function __construct(public Greeting|FixtureConfig $value) {}
}
