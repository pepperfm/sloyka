#!/usr/bin/env php
<?php

declare(strict_types=1);

use Laravel\Prompts\Prompt;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressIndicator;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Composer\InstalledVersions;
use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/OwnedProcess.php';

/** Test only: exercises the CLI choices and a controlled child, not project creation. */
// Symfony QuestionHelper propagates its own RuntimeException rather than retrying.
final class Cancelled extends \Symfony\Component\Console\Exception\RuntimeException {}

$app = new Application('Sloyka CLI spike', '0.1.0');
$command = new Command('new');
$command->addArgument('name', InputArgument::OPTIONAL)
    ->addOption('preset', null, InputOption::VALUE_REQUIRED)
    ->addOption('yes', 'y', InputOption::VALUE_NONE)
    ->addOption('probe', null, InputOption::VALUE_REQUIRED, 'Controlled child test', 'ok')
    ->setCode(static function (InputInterface $input, OutputInterface $output): int {
        $style = new SymfonyStyle($input, $output);
        $name = $input->getArgument('name');
        $preset = $input->getOption('preset');
        $probe = $input->getOption('probe');
        $validName = static fn ($value): bool => is_string($value) && preg_match('/^[a-z][a-z0-9-]{0,62}$/D', $value) === 1;
        $choices = ['http' => 'Minimal HTTP', 'vue' => 'Vue + Nuxt UI'];
        if (!in_array($probe, ['ok', 'fail', 'slow', 'tree', 'timeout'], true)) {
            return 2;
        }
        foreach (['pcntl', 'posix', 'mbstring'] as $extension) {
            if (!extension_loaded($extension)) {
                $style->error('Missing required CLI extension: ' . $extension);
                return 2;
            }
        }
        $tty = stream_isatty(STDIN) && stream_isatty(STDOUT);
        $interactive = $input->isInteractive() && $tty;
        // Prompts 0.3.28 invokes a static reflection method with an object on PHP 8.6+.
        // Re-run the rich PTY compatibility test before changing this dependency lock.
        $promptsVersion = InstalledVersions::getPrettyVersion('laravel/prompts');
        $affected = PHP_VERSION_ID >= 80600 && ltrim($promptsVersion ?? '', 'v') === '0.3.28';
        $rich = $interactive && !$affected && getenv('TERM') !== 'dumb' && $output->isDecorated();
        if (!$interactive && (!$validName($name) || !isset($choices[$preset ?? '']) || !$input->getOption('yes'))) {
            $style->error('Non-interactive mode requires name, --preset and --yes.');
            return 2;
        }
        Prompt::cancelUsing(static function (): never { throw new Cancelled('Cancelled'); });
        $previousAsync = pcntl_async_signals(true);
        $previousSignals = [];
        try {
            foreach ([SIGINT, SIGTERM] as $signal) {
                $previousSignals[$signal] = pcntl_signal_get_handler($signal);
                pcntl_signal($signal, static function (): never {
                    throw new Cancelled('Cancelled');
                });
            }
            $style->title('🥐 Sloyka');
            if ($interactive && $name === null) {
                $validator = static fn ($value) => $validName($value) ? null : 'Use a lowercase project slug.';
                if ($rich) {
                    $name = text(label: 'Project name', required: true, validate: $validator);
                } else {
                    $name = $style->ask('Project name', validator: static function ($value) use ($validator) {
                        if (($message = $validator($value)) !== null) {
                            throw new RuntimeException($message);
                        }
                        return $value;
                    });
                }
            }
            if ($interactive && $preset === null) {
                $preset = $rich
                    ? select(label: 'Choose a preset', options: $choices, default: 'http')
                    : $style->choice('Choose a preset', array_keys($choices), 'http');
            }
            if (!$validName($name) || !isset($choices[$preset ?? ''])) {
                $style->error('Invalid project name or preset.');
                return 2;
            }
            if ($interactive && !$input->getOption('yes')) {
                $accepted = $rich
                    ? confirm(label: 'Create project?', default: true)
                    : $style->confirm('Create project?', true);
                if (!$accepted) {
                    return 130;
                }
            }
            $output->writeln('SELECTED ' . $name . ' ' . $preset);
            $runner = new OwnedProcess();
            $progress = $rich ? new ProgressIndicator($output) : null;
            $progress?->start('Installing dependencies');
            if ($progress === null) {
                $output->writeln('Installing dependencies');
            }
            $program = match ($probe) {
                'slow' => 'sleep(30);',
                'fail' => 'exit(7);',
                'tree', 'timeout' => <<<'PHP'
                    $pid = pcntl_fork();
                    if ($pid < 0) { exit(9); }
                    if ($pid === 0) {
                        pcntl_signal(SIGTERM, SIG_IGN);
                        echo 'DESCENDANT ' . getmypid() . PHP_EOL;
                        fflush(STDOUT);
                        sleep(60);
                        exit(0);
                    }
                    pcntl_waitpid($pid, $status);
                    PHP,
                default => 'usleep(250000);',
            };
            try {
                $code = $runner->run(
                    [PHP_BINARY, '-r', $program],
                    static fn (int $pid) => $output->writeln('CHILD ' . $pid),
                    static fn () => $progress?->advance(),
                    $probe === 'timeout' ? 0.5 : 35,
                );
                if ($code === 130) {
                    $output->writeln('Cancelled.');
                    return 130;
                }
                if ($code === 124) {
                    $output->writeln('CHILD_TIMEOUT');
                    return 124;
                }
                if ($code !== 0) {
                    $output->writeln('CHILD_FAILED ' . $code);
                    return 1;
                }
                $output->writeln('PROBE_OK');
                return 0;
            } finally {
                $progress?->finish('Finished probe');
            }
        } catch (Cancelled) {
            $output->writeln('Cancelled.');
            return 130;
        } finally {
            foreach ($previousSignals as $signal => $handler) {
                pcntl_signal($signal, $handler);
            }
            pcntl_async_signals($previousAsync);
        }
    });
$app->addCommand($command);
$app->run();
