<?php

declare(strict_types=1);

namespace Sloyka\Auth\Identity;

/*
 * Приложение владеет поиском актуального пользователя и политикой его доступности.
 */
interface IdentityProviderContract
{
    public function findById(string $id): ?IdentityContract;
}
