<?php

declare(strict_types=1);

namespace Sloyka\Tests\Fixtures\Core;

use Sloyka\Core\Module;
use Sloyka\Core\Registration;

final readonly class TestModule implements Module
{
    /** @param list<string> $dependencies
     * @param \Closure(Registration): void|null $register
     */
    public function __construct(
        private string $name,
        private array $dependencies = [],
        private ?\Closure $register = null,
    ) {
    }

    public function id(): string
    {
        return $this->name;
    }

    public function dependencies(): array
    {
        return $this->dependencies;
    }

    public function register(Registration $registration): void
    {
        if ($this->register !== null) {
            ($this->register)($registration);
        }
    }
}
