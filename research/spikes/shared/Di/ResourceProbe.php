<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Di;

// Наблюдаемый тестовый ресурс; не реализация runtime cleanup.
final class ResourceProbe
{
    public private(set) bool $closed = false;

    public function close(): void
    {
        $this->closed = true;
    }
}
