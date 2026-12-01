<?php

declare(strict_types=1);

namespace Sloyka\Auth;

/*
 * Прикладная credential projection для входа по паролю.
 */
interface PasswordIdentityContract extends IdentityContract
{
    public function passwordHash(): string;
}
