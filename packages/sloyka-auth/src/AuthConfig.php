<?php

declare(strict_types=1);

namespace Sloyka\Auth;

/*
 * Dummy hash публичен и не относится ни к одной реальной учётной записи.
 */
final readonly class AuthConfig
{
    public function __construct(
        public ?string $loginRoute,
        public string $dummyHash,
    ) {
        if ($loginRoute !== null && trim($loginRoute) === '') {
            throw new \InvalidArgumentException('Login route cannot be empty.');
        }
    }
}
