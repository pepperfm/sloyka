<?php

declare(strict_types=1);

namespace Framework\Console;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

/* Local application console. The application decides which optional commands to register. */
final class Bake
{
    public static function application(string $root, bool $vue = false): Application
    {
        $root = realpath($root) ?: throw new \RuntimeException('Invalid application root.');
        $app = new Application('Sloyka Bake', '0.1.0');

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
                $bun = self::executable('bun');
                $env = getenv();
                $env['SLOYKA_PHP_BINARY'] = PHP_BINARY;
                $env['SLOYKA_PHP_PORT'] = (string) $port;
                $env['SLOYKA_VITE_PORT'] = (string) $vitePort;
                /* Existing consumers retain the legacy dev-origin contract. */
                $originVariable = is_file($root . '/bootstrap/app.php') ? 'SLOYKA_VITE_ORIGIN' : 'TASKS_VITE_ORIGIN';
                $env[$originVariable] = 'http://127.0.0.1:' . $vitePort;
                $output->writeln('Application: http://127.0.0.1:' . $port);
                return self::execute($root, $bun, ['run', '--parallel', 'dev:php', 'dev:vite'], $env);
            }));

        if ($vue) {
            self::registerVueCommands($app, $root);
        }

        return $app;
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
        return self::execute($root, PHP_BINARY, ['-S', '127.0.0.1:' . $port, '-t', 'public', 'router.php']);
    }

    private static function registerVueCommands(Application $app, string $root): void
    {
        $app->addCommand((new Command('types:generate'))
            ->setDescription('Generate TypeScript contracts')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Check without writing')
            ->setCode(static fn (InputInterface $input): int => self::execute(
                $root,
                PHP_BINARY,
                ['bin/types-generate', ...($input->getOption('check') ? ['--check'] : [])],
            )));

        $app->addCommand((new Command('migrate'))
            ->setDescription('Apply migrations using explicit database owner environment')
            ->addArgument('version', InputArgument::OPTIONAL, 'Target migration version', 'latest')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview migrations')
            ->setCode(static function (InputInterface $input, OutputInterface $output) use ($root): int {
                if (
                    !$input->getOption('dry-run')
                    && $input->isInteractive()
                    && !(new QuestionHelper())->ask($input, $output, new ConfirmationQuestion('Apply database migrations? [y/N] ', false))
                ) {
                    return 130;
                }
                return self::execute($root, PHP_BINARY, [
                    'bin/migrate', 'migrations:migrate', (string) $input->getArgument('version'),
                    '--no-interaction', ...($input->getOption('dry-run') ? ['--dry-run'] : []),
                ]);
            }));

        foreach (['migrate:status' => 'migrations:status', 'migrate:sync' => 'migrations:sync-metadata-storage'] as $name => $native) {
            $app->addCommand((new Command($name))
                ->setDescription($name === 'migrate:status' ? 'Show migration status' : 'Initialize migration metadata')
                ->setCode(static function (InputInterface $input, OutputInterface $output) use ($root, $native): int {
                    if (
                        $native === 'migrations:sync-metadata-storage'
                        && $input->isInteractive()
                        && !(new QuestionHelper())->ask($input, $output, new ConfirmationQuestion('Initialize migration metadata? [y/N] ', false))
                    ) {
                        return 130;
                    }
                    return self::execute($root, PHP_BINARY, ['bin/migrate', $native, '--no-interaction']);
                }));
        }
    }

    private static function executable(string $name): string
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            if ($directory === '' || !str_starts_with($directory, '/')) {
                continue;
            }
            $path = realpath($directory . '/' . $name);
            if (
                $path !== false
                && is_file($path)
                && is_executable($path)
            ) {
                return $path;
            }
        }
        throw new \RuntimeException('Executable required: ' . $name);
    }

    /**
     * Replace the CLI process so signals and exit status belong to the actual command.
     *
     * @param list<string> $args
     * @param array<string, string>|null $env
     */
    private static function execute(string $root, string $executable, array $args, ?array $env = null): int
    {
        if (!chdir($root)) {
            throw new \RuntimeException('Cannot enter application directory.');
        }
        pcntl_exec($executable, $args, $env ?? getenv());
        return 127;
    }
}
