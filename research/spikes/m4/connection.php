<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

final class OwnedConnectionFailure extends RuntimeException
{
}

function ownedConnection(?array $environment = null): Connection
{
    $host = ($environment === null ? getenv('M4_DB_HOST') : ($environment['M4_DB_HOST'] ?? false));
    $port = ($environment === null ? getenv('M4_DB_PORT') : ($environment['M4_DB_PORT'] ?? false));
    $db = ($environment === null ? getenv('M4_DB_NAME') : ($environment['M4_DB_NAME'] ?? false));
    $user = ($environment === null ? getenv('M4_DB_USER') : ($environment['M4_DB_USER'] ?? false));
    $password = ($environment === null ? getenv('M4_DB_PASSWORD') : ($environment['M4_DB_PASSWORD'] ?? false));
    $marker = ($environment === null ? getenv('M4_DB_MARKER') : ($environment['M4_DB_MARKER'] ?? false));
    if (!is_string($host) || !preg_match('~^/(?:private/)?tmp/m4-pg-[a-zA-Z0-9_-]+/sock$~D', $host)
        || !is_dir($host) || !is_string($port) || !ctype_digit($port) || (int) $port < 1024 || (int) $port > 65535
        || !in_array($db, ['framework', 'laravel', 'nuxt'], true)
        || !in_array($user, [$db . '_owner', $db . '_runtime'], true)
        || !is_string($password) || !preg_match('/^[a-f0-9]{64}$/D', $password)
        || !is_string($marker) || !preg_match('/^[a-f0-9]{32}$/D', $marker)) {
        throw new OwnedConnectionFailure('configuration');
    }
    $connection = DriverManager::getConnection([
        'driver' => 'pdo_pgsql',
        'host' => $host,
        'port' => (int) $port,
        'dbname' => $db,
        'user' => $user,
        'password' => $password,
        'driverOptions' => [PDO::ATTR_EMULATE_PREPARES => false],
    ]);
    try {
        $identity = $connection->fetchNumeric('SELECT current_database(), current_user, marker FROM runner_guard.identity');
        if ($identity !== [$db, $user, $marker]) {
            throw new OwnedConnectionFailure('identity');
        }
        $connection->executeStatement("SET TIME ZONE 'UTC'");

        return $connection;
    } catch (OwnedConnectionFailure $error) {
        $connection->close();
        throw $error;
    } catch (Throwable) {
        $connection->close();
        throw new OwnedConnectionFailure('connection');
    }
}
