<?php

declare(strict_types=1);

namespace Sloyka\Tests\Fixtures\Auth;

use Doctrine\DBAL\Connection;
use Sloyka\Auth\Identity\IdentityProviderContract;

final class Provider implements IdentityProviderContract
{
    private int $lookups = 0;

    public function __construct(private readonly Connection $db)
    {
        \verifyOwnedTasks($db);
    }

    public function findById(string $id): ?Identity
    {
        $this->lookups++;
        $value = $this->db->fetchOne('SELECT id FROM m5_users WHERE id = ?', [$id]);

        return is_string($value) ? new Identity($value) : null;
    }

    public function lookups(): int
    {
        return $this->lookups;
    }

    public function credentials(string $login): ?Credentials
    {
        $row = $this->db->fetchAssociative('SELECT id, password_hash FROM m5_users WHERE login = ?', [$login]);
        if ($row === false) {
            return null;
        }
        if (!is_string($row['id']) || !is_string($row['password_hash'])) {
            throw new \LogicException('Invalid fixture credentials.');
        }

        return new Credentials($row['id'], $row['password_hash']);
    }
}
