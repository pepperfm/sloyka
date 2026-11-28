<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Di;

final readonly class ScalarInput
{
    public function __construct(public string $value) {}
}
