<?php

declare(strict_types=1);

namespace Sloyka\Tests\Fixtures\Auth;

/*
 * Test-only barrier for independently running SAPI workers.
 */
final class RaceGate
{
    public static function ready(string $name): void
    {
        if (file_put_contents(self::path("$name.ready"), 'ready') === false) {
            throw new \RuntimeException('Cannot signal fixture barrier.');
        }
    }

    public static function pause(string $name): void
    {
        self::ready($name);
        $release = self::path("$name.release");
        $deadline = microtime(true) + 5;
        do {
            clearstatcache(true, $release);
            if (is_file($release)) {
                return;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);

        throw new \RuntimeException('Fixture barrier timed out.');
    }

    private static function path(string $name): string
    {
        $directory = getenv('AUTH_FIXTURE_RACE_DIR');
        if (!is_string($directory) || !is_dir($directory)) {
            throw new \LogicException('Missing fixture barrier directory.');
        }

        return "$directory/$name";
    }
}
