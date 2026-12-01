<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ExistingConfiguration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Tools\Console\Command;
use Sloyka\Core\Application;
use Sloyka\Database\Connection\ConnectionLifecycle;
use Sloyka\Database\DatabaseModule;
use Symfony\Component\Console\Application as Console;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;

$root = getcwd() ?: throw new \RuntimeException('Cannot determine application directory.');
require "$root/vendor/autoload.php";

if (!class_exists(DependencyFactory::class)) {
    fwrite(STDERR, "Migrations require doctrine/migrations.\n");
    exit(1);
}

$lifecycle = null;
$code = 1;
try {
    if (!isset($argv) || !in_array('--no-interaction', $argv, true)) {
        fwrite(STDERR, "Explicit --no-interaction is required.\n");
        exit(2);
    }
    $loadConfig = require "$root/config/database.php";
    try {
        $config = $loadConfig(allowLocal: false);
    } catch (\InvalidArgumentException $error) {
        /* Only our validated config messages are public; no driver exception/trace. */
        fwrite(STDERR, 'Invalid database configuration: ' . $error->getMessage() . PHP_EOL);
        exit(2);
    }
    $app = Application::configure($root)->with(new DatabaseModule(static fn() => $config))->build();
    $lifecycle = $app->get(ConnectionLifecycle::class);
    $connection = $app->get(Connection::class);
    $configuration = require "$root/config/migrations.php";
    $factory = DependencyFactory::fromConnection(new ExistingConfiguration($configuration), new ExistingConnection($connection));
    $cli = new Console('Sloyka migrations');
    $cli->setAutoExit(false);
    $cli->setCatchExceptions(false);
    $cli->addCommands([
        new Command\MigrateCommand($factory),
        new Command\StatusCommand($factory),
        new Command\SyncMetadataCommand($factory),
    ]);
    /* Keep native output buffered until success. Status uses structured upstream */
    /* counters rather than printing the database identity table. */
    $input = new ArgvInput();
    $output = new BufferedOutput();
    if (in_array('--dry-run', $argv, true)) {
        $output->setVerbosity(BufferedOutput::VERBOSITY_VERY_VERBOSE);
    }
    $code = $cli->run($input, $output);
    if ($code === 0) {
        if (in_array($input->getFirstArgument(), ['migrations:status', 'status'], true)) {
            $calculator = $factory->getMigrationStatusCalculator();
            printf(
                "Executed: %d\nAvailable: %d\nNew: %d\nExecuted unavailable: %d\n",
                count($factory->getMetadataStorage()->getExecutedMigrations()),
                count($factory->getMigrationPlanCalculator()->getMigrations()),
                count($calculator->getNewMigrations()),
                count($calculator->getExecutedUnavailableMigrations()),
            );
        } else {
            $native = $output->fetch();
            /* The configured password must never appear in successful CLI output. */
            $parameters = $config->parameters();
            echo str_replace($parameters['password'], '[redacted]', $native);
        }
        echo "Migration command completed.\n";
    } else {
        fwrite(STDERR, "Migration command failed.\n");
    }
} catch (\Throwable $error) {
    $state = null;
    for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
        if ($cause instanceof DriverException) {
            $state = $cause->getSQLState();
            break;
        }
    }
    fwrite(STDERR, 'Migration command failed' . ($state === null ? '.' : ' (SQLSTATE ' . $state . ').') . PHP_EOL);
    $code = 1;
} finally {
    try {
        $lifecycle?->close();
    } catch (\Throwable) {
        fwrite(STDERR, "Database cleanup failed.\n");
        $code = 1;
    }
}

exit($code);
