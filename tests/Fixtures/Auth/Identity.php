<?php

declare(strict_types=1);

namespace Sloyka\Tests\Fixtures\Auth;

use Sloyka\Auth\Identity\IdentityContract;

final readonly class Identity implements IdentityContract
{
    public function __construct(private string $id)
    {
    }

    public function authId(): string
    {
        return $this->id;
    }
}
