<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Di;

final readonly class Consumer
{
    public function __construct(
        public Greeting $greeting,
        public FixtureConfig $config,
    ) {}

    public function message(): string
    {
        return $this->config->prefix . ':' . $this->greeting->message();
    }
}
