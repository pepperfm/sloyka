<?php

declare(strict_types=1);

namespace Framework\Console\Commands;

use Framework\Console\Process;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class ServerCommands
{
    public static function register(Application $app, string $root, bool $vue): void
    {
        $app->addCommand((new Command('serve'))
            ->setDescription('Start the local PHP development server')
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Loopback port', $vue ? '45174' : '8000')
            ->setCode(static function (InputInterface $input, OutputInterface $output) use ($root): int {
                $port = self::port($input->getOption('port'));
                return self::serve($root, $port, $output);
            }));

        $app->addCommand((new Command('dev'))
            ->setDescription($vue ? 'Start PHP and Vite together' : 'Start the local PHP server')
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Loopback PHP port', $vue ? '45174' : '8000')
            ->addOption('vite-port', null, InputOption::VALUE_REQUIRED, 'Loopback Vite port (Vue)', '45173')
            ->setCode(static function (InputInterface $input, OutputInterface $output) use ($root, $vue): int {
                $port = self::port($input->getOption('port'));
                if (!$vue) {
                    return self::serve($root, $port, $output);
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
                $output->writeln('Application: http://127.0.0.1:' . $port);
                return Process::execute($root, $bun, ['run', '--parallel', 'dev:php', 'dev:vite'], $env);
            }));
    }

    private static function port(mixed $value): int
    {
        $port = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
        if ($port === false) {
            throw new \RuntimeException('Invalid loopback port.');
        }

        return $port;
    }

    private static function serve(string $root, int $port, OutputInterface $output): int
    {
        if (!is_dir($root . '/public') || !is_file($root . '/router.php')) {
            $output->writeln('<error>Missing application public directory or router.</error>');
            return 1;
        }
        $output->writeln('Application: http://127.0.0.1:' . $port);
        return Process::execute($root, PHP_BINARY, ['-S', '127.0.0.1:' . $port, '-t', 'public', 'router.php']);
    }
}
