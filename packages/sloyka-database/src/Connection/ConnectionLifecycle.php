<?php

declare(strict_types=1);

namespace Sloyka\Database\Connection;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

/*
 * Владелец ресурса одного application graph. Не управляет commit бизнес-операций.
 */
final class ConnectionLifecycle
{
    private ?Connection $connection = null;

    private bool $closed = false;

    /**
     * @param \Closure(): DatabaseConfig $config
     */
    public function __construct(private readonly \Closure $config)
    {
    }

    /**
     * @return array<string, bool>
     */
    public function __debugInfo(): array
    {
        return ['resolved' => $this->connection !== null, 'closed' => $this->closed];
    }

    public function connection(): Connection
    {
        if ($this->closed) {
            throw new \LogicException('Database operation is closed.');
        }

        return $this->connection ??= DriverManager::getConnection(($this->config)()->parameters());
    }

    public function close(): void
    {
        $connection = $this->connection;
        $this->connection = null;
        $this->closed = true;
        if ($connection === null) {
            return;
        }

        try {
            while ($connection->isTransactionActive()) {
                $level = $connection->getTransactionNestingLevel();
                $connection->rollBack();
                if ($connection->getTransactionNestingLevel() >= $level) {
                    throw new \LogicException('Database rollback did not reduce transaction depth.');
                }
            }
        } finally {
            $connection->close();
        }
    }
}
