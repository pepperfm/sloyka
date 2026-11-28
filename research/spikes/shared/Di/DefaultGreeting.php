<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Di;

final readonly class DefaultGreeting implements Greeting
{
    public function message(): string
    {
        return 'hello';
    }
}
