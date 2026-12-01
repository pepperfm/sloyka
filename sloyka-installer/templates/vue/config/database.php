<?php

declare(strict_types=1);

use Sloyka\Database\Connection\DatabaseConfig;

/* Explicit process environment takes precedence as a complete profile, not field by field. */
return static function (bool $allowLocal = true): DatabaseConfig {
    $keys = [
        'name' => 'SLOYKA_DB_NAME',
        'user' => 'SLOYKA_DB_USER',
        'password' => 'SLOYKA_DB_PASSWORD',
        'host' => 'SLOYKA_DB_HOST',
        'socket' => 'SLOYKA_DB_SOCKET',
        'port' => 'SLOYKA_DB_PORT',
    ];
    $environment = [];
    foreach ($keys as $key => $variable) {
        if (getenv('TASKS_DB_' . strtoupper($key)) !== false) {
            throw new \InvalidArgumentException('Legacy database environment is not supported here; use a complete SLOYKA_DB_* profile.');
        }
        $value = getenv($variable);
        if ($value !== false) {
            $environment[$key] = $value;
        }
    }

    if (!$allowLocal && $environment === []) {
        throw new \InvalidArgumentException('Migrations require an explicit database environment profile.');
    }

    $local = __DIR__ . '/database.local.php';
    $values = $environment !== [] || !$allowLocal ? $environment : (is_file($local) ? require $local : []);
    if (!is_array($values)) {
        throw new \InvalidArgumentException('Invalid local database configuration.');
    }

    $optional = static function (string $key) use ($values): ?string {
        $value = $values[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw new \InvalidArgumentException("Invalid database setting: $key");
        }
        return $value;
    };
    $required = static fn(string $key): string => $optional($key)
        ?? throw new \InvalidArgumentException("Missing database setting: $key");
    $port = $required('port');
    if (!ctype_digit($port) || strlen($port) > 5) {
        throw new \InvalidArgumentException('Invalid database port.');
    }

    return new DatabaseConfig(
        $required('name'),
        $required('user'),
        $required('password'),
        host: $optional('host'),
        socket: $optional('socket'),
        port: (int) $port,
    );
};
