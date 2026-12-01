<?php

declare(strict_types=1);

namespace Framework\Console\Commands;

use Framework\Console\Process;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

final class TypeCommands
{
    public static function register(Application $app, string $root): void
    {
        $app->addCommand((new Command('types:generate'))
            ->setDescription('Generate TypeScript contracts')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Check without writing')
            ->setCode(static fn (InputInterface $input): int => Process::execute(
                $root,
                PHP_BINARY,
                ['bin/types-generate', ...($input->getOption('check') ? ['--check'] : [])],
            )));
    }
}
