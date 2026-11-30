<?php

declare(strict_types=1);

use Doctrine\Migrations\Configuration\Configuration;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ExistingConfiguration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\Storage\TableMetadataStorageConfiguration;
use Doctrine\Migrations\Tools\Console\Command;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;

require __DIR__ . '/vendor/autoload.php';
require dirname(__DIR__) . '/connection.php';

$connection = null;
try {
    if (getenv('M4_DB_USER') !== getenv('M4_DB_NAME') . '_owner') {
        throw new RuntimeException('Migration requires owner role');
    }
    $connection = ownedConnection();
    $configuration = new Configuration($connection);
    $configuration->addMigrationsDirectory('M4\\Migrations', __DIR__ . '/fixtures');
    if (getenv('M4_FAIL_MIGRATION') === '1') {
        $configuration->addMigrationsDirectory('M4\\Failure', __DIR__ . '/failure');
    }
    $configuration->setAllOrNothing(true);
    $metadata = new TableMetadataStorageConfiguration();
    $metadata->setTableName('m4_migration_versions');
    $configuration->setMetadataStorageConfiguration($metadata);
    $factory = DependencyFactory::fromConnection(new ExistingConfiguration($configuration), new ExistingConnection($connection));
    $cli = new Application('M4 migrations');
    $cli->setAutoExit(false);
    $cli->setCatchExceptions(false);
    $cli->addCommands([
        new Command\MigrateCommand($factory),
        new Command\StatusCommand($factory),
        new Command\SyncMetadataCommand($factory),
    ]);
    $output = new BufferedOutput();
    $code = $cli->run(new ArgvInput(), $output);
    // Native status includes DB endpoint metadata. Do not emit it to evidence.
    if ($code === 0) {
        echo "Native migration command PASS\n";
    }

} catch (Throwable $error) {
    $state = null;
    for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
        if ($cause instanceof \Doctrine\DBAL\Exception\DriverException) {
            $state = $cause->getSQLState();
            break;
        }
    }
    $reason = $error->getMessage() === 'Migration requires owner role'
        ? 'owner role required'
        : ($state === null ? 'unexpected failure' : 'SQLSTATE ' . $state);
    fwrite(STDERR, 'Migration command rejected: ' . $reason . PHP_EOL);
    $code = 1;
} finally {
    $connection?->close();
}

exit($code);
