<?php

declare(strict_types=1);

use Sloyka\Database\Connection\DatabaseConfig;

/* Общая конфигурация runtime и CLI; окружение читается только при разрешении. */
return static function (): DatabaseConfig {
    $optional = static function (string $name): ?string {
        $value = getenv($name);

        return $value === false || $value === '' ? null : $value;
    };
    $required = static fn(string $name): string => $optional($name)
        ?? throw new \InvalidArgumentException("Missing environment variable: $name");
    $port = $required('TASKS_DB_PORT');
    if (!ctype_digit($port) || strlen($port) > 5) {
        throw new \InvalidArgumentException('Invalid database port.');
    }

    return new DatabaseConfig(
        $required('TASKS_DB_NAME'),
        $required('TASKS_DB_USER'),
        $required('TASKS_DB_PASSWORD'),
        host: $optional('TASKS_DB_HOST'),
        socket: $optional('TASKS_DB_SOCKET'),
        port: (int) $port,
    );
};
