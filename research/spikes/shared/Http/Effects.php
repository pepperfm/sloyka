<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Http;

// Test-only observable state, never a runtime logger.
final class Effects
{
    /** @var list<string> */
    public private(set) array $steps = [];
    public private(set) bool $closed = false;
    private bool $routeActive = false;

    public function mark(string $step): void
    {
        $this->steps[] = $step;
    }

    public function enterRoute(): void
    {
        $this->routeActive = true;
        $this->mark('route.in');
    }

    public function leaveRoute(): void
    {
        if ($this->routeActive) {
            $this->routeActive = false;
            $this->mark('route.out');
        }
    }

    public function close(): void
    {
        $this->closed = true;
        $this->mark('cleanup');
    }
}
