<?php

declare(strict_types=1);

namespace Sloyka\Database;

use Sloyka\Database\Connection\ConnectionLifecycle;
use Sloyka\Database\Connection\DatabaseConfig;
use Doctrine\DBAL\Connection;
use Sloyka\Core\Composition\ModuleContract;
use Sloyka\Core\Composition\Registration;

use function DI\factory;

final readonly class DatabaseModule implements ModuleContract
{
    /**
     * @param \Closure(): DatabaseConfig $config
     */
    public function __construct(private \Closure $config)
    {
    }

    /**
     * @return array<never, never>
     */
    public function __debugInfo(): array
    {
        return [];
    }

    public function id(): string
    {
        return 'database';
    }

    /**
     * @return list<string>
     */
    public function dependencies(): array
    {
        return [];
    }

    public function register(Registration $registration): void
    {
        $config = $this->config;
        $registration->define(ConnectionLifecycle::class, factory(static fn(): ConnectionLifecycle => new ConnectionLifecycle($config)), overridable: false);
        $registration->define(Connection::class, factory(static fn(ConnectionLifecycle $lifecycle): Connection => $lifecycle->connection()), overridable: false);
    }
}
