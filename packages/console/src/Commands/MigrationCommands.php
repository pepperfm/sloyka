<?php

declare(strict_types=1);

namespace Sloyka\Console\Commands;

use Sloyka\Console\Process;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

final class MigrationCommands
{
    public static function register(Application $app, string $root): void
    {
        $modern = is_file($root . '/bootstrap/app.php');
        $script = $modern ? dirname(__DIR__) . '/Runtime/migrate.php' : 'bin/migrate';
        $migrate = (new Command('migrate'))
            ->setDescription('Apply migrations using explicit database owner environment')
            ->addArgument('version', InputArgument::OPTIONAL, 'Target migration version', 'latest')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview migrations')
            ->setCode(static function (InputInterface $input, OutputInterface $output) use ($root, $script, $modern): int {
                if (
                    !$input->getOption('dry-run')
                    && $input->isInteractive()
                    && !(new QuestionHelper())->ask($input, $output, new ConfirmationQuestion('Apply database migrations? [y/N] ', false))
                ) {
                    return 130;
                }
                return Process::execute($root, PHP_BINARY, [
                    $script, 'migrations:migrate', (string) $input->getArgument('version'),
                    '--no-interaction', ...($input->getOption('dry-run') ? ['--dry-run'] : []),
                    ...($modern && $input->getOption('allow-no-migration') ? ['--allow-no-migration'] : []),
                ]);
            });
        if ($modern) {
            $migrate->addOption('allow-no-migration', null, InputOption::VALUE_NONE, 'Allow an empty migration set');
        }
        $app->addCommand($migrate);

        foreach (['migrate:status' => 'migrations:status', 'migrate:sync' => 'migrations:sync-metadata-storage'] as $name => $native) {
            $app->addCommand((new Command($name))
                ->setDescription($name === 'migrate:status' ? 'Show migration status' : 'Initialize migration metadata')
                ->setCode(static function (InputInterface $input, OutputInterface $output) use ($root, $native, $script): int {
                    if (
                        $native === 'migrations:sync-metadata-storage'
                        && $input->isInteractive()
                        && !(new QuestionHelper())->ask($input, $output, new ConfirmationQuestion('Initialize migration metadata? [y/N] ', false))
                    ) {
                        return 130;
                    }
                    return Process::execute($root, PHP_BINARY, [$script, $native, '--no-interaction']);
                }));
        }
    }
}
