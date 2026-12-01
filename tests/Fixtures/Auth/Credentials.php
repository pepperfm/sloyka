<?php

declare(strict_types=1);

namespace Sloyka\Tests\Fixtures\Auth;

use Sloyka\Auth\Identity\PasswordIdentityContract;

final readonly class Credentials implements PasswordIdentityContract
{
    public function __construct(private string $id, private string $hash)
    {
    }

    public function authId(): string
    {
        return $this->id;
    }

    public function passwordHash(): string
    {
        return $this->hash;
    }
}
