<?php

declare(strict_types=1);

namespace Sloyka\Core\Composition;

interface ModuleContract
{
    public function id(): string;

    /**
     * @return list<string>
     */
    public function dependencies(): array;

    public function register(Registration $registration): void;
}
