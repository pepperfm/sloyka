<?php

declare(strict_types=1);

namespace App;

use Doctrine\DBAL\Connection;
use Sloyka\Auth\Identity\IdentityProviderContract;

final readonly class IdentityProvider implements IdentityProviderContract
{
    public function __construct(private Connection $db)
    {
    }

    public function findById(string $id): ?Identity
    {
        $value = $this->db->fetchOne('SELECT id FROM users WHERE id = ?', [$id]);

        return is_string($value) ? new Identity($value) : null;
    }

    public function credentials(string $login): ?Credentials
    {
        $row = $this->db->fetchAssociative('SELECT id, password_hash FROM users WHERE login = ?', [$login]);
        if ($row === false) {
            return null;
        }
        if (!is_string($row['id']) || !is_string($row['password_hash'])) {
            throw new \LogicException('Invalid fixture credentials.');
        }

        return new Credentials($row['id'], $row['password_hash']);
    }
}
