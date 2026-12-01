<?php

declare(strict_types=1);

namespace Sloyka\Console\Commands;

use Sloyka\Console\Process;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class ServerCommands
{
    public static function register(Application $app, string $root, bool $vue, bool $diagnostics = false): void
    {
        $serve = (new Command('serve'))
            ->setDescription('Start the local PHP development server')
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Loopback port', $vue ? '45174' : '8000')
            ->setCode(static function (InputInterface $input, OutputInterface $output) use ($root, $vue, $diagnostics): int {
                $port = self::port($input->getOption('port'));
                $debug = $diagnostics ? self::debug($input) : null;

                return self::serve($root, $port, $output, $vue, $debug);
            });
        $dev = (new Command('dev'))
            ->setDescription($vue ? 'Start PHP and Vite together' : 'Start the local PHP server')
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Loopback PHP port', $vue ? '45174' : '8000')
            ->addOption('vite-port', null, InputOption::VALUE_REQUIRED, 'Loopback Vite port (Vue)', '45173')
            ->setCode(static function (InputInterface $input, OutputInterface $output) use ($root, $vue, $diagnostics): int {
                $port = self::port($input->getOption('port'));
                $debug = $diagnostics ? self::debug($input) : null;
                if (!$vue) {
                    return self::serve($root, $port, $output, $vue, $debug);
                }
                $vitePort = self::port($input->getOption('vite-port'));
                if ($port === $vitePort) {
                    throw new \RuntimeException('PHP and Vite ports must differ.');
                }
                if (!is_file($root . '/node_modules/vite/bin/vite.js')) {
                    $output->writeln('<error>Run bun install first.</error>');

                    return 1;
                }
                $bun = Process::executable('bun');
                $env = getenv();
                $env['SLOYKA_PHP_BINARY'] = PHP_BINARY;
                $env['SLOYKA_PHP_PORT'] = (string) $port;
                $env['SLOYKA_VITE_PORT'] = (string) $vitePort;
                /* Existing consumers retain the legacy dev-origin contract. */
                $originVariable = is_file($root . '/bootstrap/app.php') ? 'SLOYKA_VITE_ORIGIN' : 'TASKS_VITE_ORIGIN';
                $env[$originVariable] = 'http://127.0.0.1:' . $vitePort;
                if ($diagnostics) {
                    /* Only the PHP child receives the explicit app debug flag. */
                    unset($env['SLOYKA_APP_DEBUG']);
                }
                $output->writeln('Application: http://127.0.0.1:' . $port);

                return Process::execute($root, $bun, ['run', '--parallel', $debug === true ? 'dev:php:debug' : 'dev:php', 'dev:vite'], $env);
            });
        if ($diagnostics) {
            foreach ([$serve, $dev] as $command) {
                $command->addOption('debug', null, InputOption::VALUE_NONE, 'Enable sanitized local exception diagnostics');
            }
        }
        $app->addCommand($serve);
        $app->addCommand($dev);
    }

    private static function debug(InputInterface $input): bool
    {
        $value = getenv('SLOYKA_APP_DEBUG');
        if ($value !== false && !in_array($value, ['0', '1'], true)) {
            throw new \InvalidArgumentException('Invalid SLOYKA_APP_DEBUG: expected 0 or 1.');
        }

        return $input->getOption('debug') === true || $value === '1';
    }

    private static function port(mixed $value): int
    {
        $port = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
        if ($port === false) {
            throw new \RuntimeException('Invalid loopback port.');
        }

        return $port;
    }

    private static function serve(string $root, int $port, OutputInterface $output, bool $vue, ?bool $debug = null): int
    {
        $router = is_file($root . '/bootstrap/app.php')
            ? dirname(__DIR__) . '/Runtime/' . ($vue ? 'vue-server.php' : 'http-server.php')
            : $root . '/router.php';
        if (!is_dir($root . '/public') || !is_file($router)) {
            $output->writeln('<error>Missing application public directory or router.</error>');

            return 1;
        }
        $env = getenv();
        if ($debug !== null) {
            $env['SLOYKA_APP_DEBUG'] = $debug ? '1' : '0';
        }
        $output->writeln('Application: http://127.0.0.1:' . $port);

        return Process::execute($root, PHP_BINARY, ['-S', '127.0.0.1:' . $port, '-t', $root . '/public', $router], $env);
    }
}
