<?php

declare(strict_types=1);

namespace Framework\Core;

interface Module
{
    public function id(): string;

    /** @return list<string> */
    public function dependencies(): array;

    public function register(Registration $registration): void;
}
