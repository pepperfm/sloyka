<?php

declare(strict_types=1);

namespace Sloyka\Database\Connection;

/*
 * Явная конфигурация одного подключения PostgreSQL, без DSN и env.
 */
final readonly class DatabaseConfig
{
    public function __construct(
        public string $database,
        public string $user,
        #[\SensitiveParameter]
        private string $password,
        public ?string $host = null,
        public ?string $socket = null,
        public int $port = 5432,
        public string $driver = 'pdo_pgsql',
    ) {
        if ($driver !== 'pdo_pgsql') {
            throw new \InvalidArgumentException('Unsupported database driver.');
        }
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException('Invalid database port.');
        }
        if (($host === null) === ($socket === null)) {
            throw new \InvalidArgumentException('Specify exactly one database host or socket.');
        }
        if (
            $host !== null
            && filter_var($host, FILTER_VALIDATE_IP) === false
            && preg_match('/^[a-zA-Z0-9](?:[a-zA-Z0-9.-]*[a-zA-Z0-9])?$/D', $host) !== 1
        ) {
            throw new \InvalidArgumentException('Invalid database host.');
        }
        if ($socket !== null && preg_match('~^/(?:[A-Za-z0-9_.-]+/)*[A-Za-z0-9_.-]+$~D', $socket) !== 1) {
            throw new \InvalidArgumentException('Invalid database socket directory.');
        }
        if (
            preg_match('/^[a-zA-Z0-9_][a-zA-Z0-9_.-]*$/D', $database) !== 1
            || preg_match('/^[a-zA-Z0-9_][a-zA-Z0-9_.-]*$/D', $user) !== 1
            || $password === ''
            || str_contains($password, "\0")
        ) {
            throw new \InvalidArgumentException('Invalid database credentials or name.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['driver' => $this->driver, 'configuration' => '[redacted]'];
    }

    /**
     * @return array{driver: 'pdo_pgsql', host: string, port: int, dbname: string, user: string, password: string}
     */
    public function parameters(): array
    {
        return [
            'driver' => 'pdo_pgsql',
            'host' => $this->socket ?? $this->host ?? throw new \InvalidArgumentException('Missing endpoint.'),
            'port' => $this->port,
            'dbname' => $this->database,
            'user' => $this->user,
            'password' => $this->password,
        ];
    }
}
