<?php

declare(strict_types=1);

namespace Sloyka\Tests\Fixtures\Types;

final class SlugController
{
    public function show(string $slug): string
    {
        throw new \LogicException('Controller must not run: ' . $slug);
    }
}
