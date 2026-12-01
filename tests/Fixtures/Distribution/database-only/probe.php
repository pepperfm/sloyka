<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Framework\Core\Application;
use Framework\Database\ConnectionLifecycle;
use Framework\Database\DatabaseConfig;
use Framework\Database\DatabaseModule;

require __DIR__ . '/vendor/autoload.php';

final class ProbeFailure extends \RuntimeException
{
}

function verify(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new \ProbeFailure($reason);
    }
}

function config(string $prefix = 'M4_DB_'): DatabaseConfig
{
    $read = static function (string $key) use ($prefix): string {
        $value = getenv($prefix . $key);
        if (!is_string($value) || $value === '') {
            throw new \RuntimeException('Owned endpoint required.');
        }

        return $value;
    };
    $socket = $read('HOST');
    $port = $read('PORT');
    $database = $read('NAME');
    $user = $read('USER');
    verify(preg_match('~^/(?:private/)?tmp/m4-pg-[a-zA-Z0-9_-]+/sock$~D', $socket) === 1 && is_dir($socket), 'Unexpected socket.');
    verify(ctype_digit($port) && (int) $port >= 1024 && (int) $port <= 65535, 'Unexpected port.');
    verify(in_array($database, ['framework', 'laravel', 'nuxt'], true) && $user === $database . '_runtime', 'Unexpected role.');

    return new DatabaseConfig($database, $user, $read('PASSWORD'), socket: $socket, port: (int) $port);
}

function checkIdentity(Connection $db, string $prefix): void
{
    verify($db->fetchNumeric('SELECT current_database(), current_user, marker FROM runner_guard.identity') === [
        getenv($prefix . 'NAME'), getenv($prefix . 'USER'), getenv($prefix . 'MARKER'),
    ], 'Wrong owned database identity.');
}

try {
    foreach ([Application::class, DatabaseModule::class, Connection::class] as $class) {
        $path = (new \ReflectionClass($class))->getFileName();
        verify($path !== false && str_starts_with($path, __DIR__ . '/vendor/'), 'Non-local consumer class.');
    }
    foreach (['Framework\\Http\\HttpModule', 'Framework\\Types\\ContractGenerator', 'Doctrine\\Migrations\\DependencyFactory'] as $class) {
        verify(!class_exists($class), 'Unexpected optional class.');
    }
    $cold = Application::configure(__DIR__)->with(new DatabaseModule(static fn (): never => throw new \LogicException('Config resolved.')));
    $cold->declare();
    $cold->build()->get(ConnectionLifecycle::class)->close();
    $app = Application::configure(__DIR__)->with(new DatabaseModule(static fn (): DatabaseConfig => config()))->build();
    $other = Application::configure(__DIR__)->with(new DatabaseModule(static fn (): DatabaseConfig => config('M4_OTHER_')))->build();
    $db = $app->get(Connection::class);
    $second = $other->get(Connection::class);
    try {
        verify(!$db->isConnected() && !$second->isConnected(), 'Physical connection not lazy.');
        checkIdentity($db, 'M4_DB_');
        checkIdentity($second, 'M4_OTHER_');
        verify($db === $app->get(Connection::class) && $db !== $second, 'Graph identity failed.');
        verify($db->fetchOne('SELECT pg_backend_pid()') !== $second->fetchOne('SELECT pg_backend_pid()'), 'Shared backend.');
        $db->beginTransaction();
        $db->executeStatement('INSERT INTO consumer_probe VALUES (1)');
        $db->beginTransaction();
        $db->executeStatement('INSERT INTO consumer_probe VALUES (2)');
    } finally {
        $app->get(ConnectionLifecycle::class)->close();
        $other->get(ConnectionLifecycle::class)->close();
    }
    verify(!$db->isConnected() && !$second->isConnected(), 'Connections not closed.');
    echo "Independent database consumer / lazy DI / nested rollback PASS\n";
} catch (\ProbeFailure $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} catch (\Throwable $error) {
    fwrite(STDERR, 'Database consumer failed (' . $error::class . ') at line ' . $error->getLine() . PHP_EOL);
    exit(1);
}
