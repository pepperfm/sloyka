<?php

declare(strict_types=1);

namespace Sloyka\Auth\Identity;

/*
 * Прикладная identity; не подразумевает ORM или password credentials.
 */
interface IdentityContract
{
    public function authId(): string;
}
