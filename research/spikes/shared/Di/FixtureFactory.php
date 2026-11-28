<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Di;

final readonly class FixtureFactory
{
    public function __construct(private FixtureConfig $config) {}

    public function create(): Consumer
    {
        return new Consumer(new DefaultGreeting(), $this->config);
    }
}
