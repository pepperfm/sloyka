<?php

declare(strict_types=1);

namespace Sloyka\Console\Runtime;

use Sloyka\Console\Bake;

/*
 * Replace Bake with the selected process; no supervisor.
 */
final class Process
{
    public static function executable(string $name): string
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            if ($directory === '' || !str_starts_with($directory, '/')) {
                continue;
            }
            $path = realpath("$directory/$name");
            if (
                $path !== false
                && is_file($path)
                && is_executable($path)
            ) {
                return $path;
            }
        }
        throw new \RuntimeException("Executable required: $name");
    }

    /**
     * Replace the CLI process so signals and exit status belong to the actual command.
     *
     * @param list<string> $args
     * @param array<string, string>|null $env
     */
    public static function execute(string $root, string $executable, array $args, ?array $env = null): int
    {
        if (!chdir($root)) {
            throw new \RuntimeException('Cannot enter application directory.');
        }
        pcntl_exec($executable, $args, $env ?? getenv());

        return 127;
    }
}
