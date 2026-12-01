<?php

declare(strict_types=1);

namespace Sloyka\Console\Commands;

use Sloyka\Console\Runtime\Process;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

final class TypeCommands
{
    public static function register(Application $app, string $root): void
    {
        $script = is_file("$root/bootstrap/app.php")
            ? dirname(__DIR__) . '/Runtime/types-generate.php'
            : 'bin/types-generate';
        $app->addCommand(new Command('types:generate')
            ->setDescription('Generate TypeScript contracts')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Check without writing')
            ->setCode(static fn(InputInterface $input): int => Process::execute(
                $root,
                PHP_BINARY,
                [$script, ...($input->getOption('check') ? ['--check'] : [])],
            )));
    }
}
