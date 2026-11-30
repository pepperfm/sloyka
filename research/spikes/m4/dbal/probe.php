<?php

declare(strict_types=1);

use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\ParameterType;

require __DIR__ . '/vendor/autoload.php';
require dirname(__DIR__) . '/connection.php';

function check(bool $value, string $label): void
{
    if (!$value) {
        throw new RuntimeException($label);
    }
    echo $label . ": PASS\n";
}

function expectState(callable $operation, string $state): void
{
    try {
        $operation();
    } catch (DriverException $error) {
        check($error->getSQLState() === $state, 'SQLSTATE ' . $state);
        return;
    }
    throw new RuntimeException('Expected SQLSTATE ' . $state);
}

try {
    $db = ownedConnection();
    if (($argv[1] ?? '') === '--connection-only') {
        check($db->fetchOne('SELECT 1') === 1, 'owned connection');
        $db->close();
        exit(0);
    }
    $values = $db->fetchAssociative("SELECT true AS t, false AS f, 9007199254740991::bigint AS safe, 9007199254740993::bigint AS unsafe, 12345678901234567890.123456789::numeric AS precise, NULL::text AS nil, TIMESTAMPTZ '2026-01-01 03:00:00+03' AS stamp, current_setting('TimeZone') AS tz");
    check($values['t'] === true && $values['f'] === false, 'native bool');
    check($values['safe'] === 9007199254740991 && $values['unsafe'] === 9007199254740993, 'native bigint exact, unsafe for JS');
    check($values['precise'] === '12345678901234567890.123456789', 'numeric string precision');
    check($values['nil'] === null && $values['stamp'] === '2026-01-01 00:00:00+00' && $values['tz'] === 'UTC', 'null and UTC timestamp string');
    $literal = "x'); DROP TABLE dbal_probe;--";
    $db->executeStatement('INSERT INTO dbal_probe(id, title, completed) VALUES (?, ?, ?)', [1, $literal, false], [ParameterType::INTEGER, ParameterType::STRING, ParameterType::BOOLEAN]);
    check($db->fetchAssociative('SELECT title, completed FROM dbal_probe WHERE id = ?', [1], [ParameterType::INTEGER]) === ['title' => $literal, 'completed' => false], 'parameterized literal / bool');
    $db->transactional(function ($connection): void {
        $connection->executeStatement("INSERT INTO dbal_probe VALUES (2, 'commit', true)");
    });
    check((int) $db->fetchOne('SELECT count(*) FROM dbal_probe WHERE id=2') === 1, 'commit');
    $rolledBack = false;
    try {
        $db->transactional(function ($connection): void {
            $connection->executeStatement("INSERT INTO dbal_probe VALUES (3, 'rollback', true)");
            throw new LogicException('intentional rollback');
        });
    } catch (LogicException $error) {
        $rolledBack = $error->getMessage() === 'intentional rollback';
    }
    check($rolledBack && (int) $db->fetchOne('SELECT count(*) FROM dbal_probe WHERE id=3') === 0, 'rollback on exception');
    $db->beginTransaction();
    $db->executeStatement("INSERT INTO dbal_probe VALUES (4, 'outer', true)");
    $db->beginTransaction();
    $db->executeStatement("INSERT INTO dbal_probe VALUES (5, 'inner', true)");
    $db->rollBack();
    $db->commit();
    check($db->fetchFirstColumn('SELECT id FROM dbal_probe ORDER BY id') === [1, 2, 4], 'nested savepoint');
    expectState(fn () => $db->executeStatement("INSERT INTO dbal_probe VALUES (1, 'duplicate', false)"), '23505');
    expectState(fn () => $db->executeStatement('INSERT INTO dbal_probe VALUES (6, NULL, false)'), '23502');
    expectState(fn () => $db->executeStatement("INSERT INTO dbal_probe VALUES (6, '', false)"), '23514');
    $db->beginTransaction();
    expectState(fn () => $db->executeStatement("INSERT INTO dbal_probe VALUES (1, 'duplicate', false)"), '23505');
    expectState(fn () => $db->fetchOne('SELECT 1'), '25P02');
    $db->rollBack();
    check($db->fetchOne('SELECT 1') === 1, 'failed transaction recovery');
    $db->beginTransaction();
    $db->executeStatement("INSERT INTO dbal_probe VALUES (7, 'uncommitted', false)");
    $db->rollBack();
    $db->close();
    check(!$db->isConnected(), 'explicit close');
    check($db->fetchOne('SELECT count(*) FROM dbal_probe WHERE id=7') === 0, 'lazy reconnect and persistence');
    $db->close();
} catch (OwnedConnectionFailure $error) {
    fwrite(STDERR, 'Owned connection rejected: ' . $error->getMessage() . PHP_EOL);
    exit(2);
} catch (Throwable $error) {
    // Do not display driver diagnostics or arbitrary exception arguments.
    fwrite(STDERR, 'DBAL probe failed at line ' . $error->getLine() . ' (' . $error::class . ")\n");
    exit(1);
}
