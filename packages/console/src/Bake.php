<?php

declare(strict_types=1);

namespace Sloyka\Console;

use Sloyka\Console\Commands\MakeCommands;
use Sloyka\Console\Commands\MigrationCommands;
use Sloyka\Console\Commands\ServerCommands;
use Sloyka\Console\Commands\TypeCommands;
use Symfony\Component\Console\Application;

/* Optional commands are explicit capabilities, not a live database probe. */
final class Bake
{
    public static function application(
        string $root,
        bool $vue = false,
        ?bool $types = null,
        ?bool $migrations = null,
        bool $generators = false,
        bool $diagnostics = false,
    ): Application {
        $generatorRoot = $root;
        $root = realpath($root) ?: throw new \RuntimeException('Invalid application root.');
        $app = new Application('Sloyka Bake', '0.1.0');
        ServerCommands::register($app, $root, $vue, $diagnostics);

        /* The two-argument API keeps its original command list for existing consumers. */
        if ($types === null ? $vue : (
            $types && is_file($root . '/bin/types-generate') && class_exists('Sloyka\\Types\\ContractGenerator')
        )) {
            TypeCommands::register($app, $root);
        }
        if ($migrations === null ? $vue : (
            $migrations && is_file($root . '/bin/migrate') && class_exists('Doctrine\\Migrations\\DependencyFactory')
            && class_exists('Sloyka\\Database\\DatabaseModule')
        )) {
            MigrationCommands::register($app, $root);
        }

        if ($generators) {
            MakeCommands::register($app, $generatorRoot, $vue);
        }

        return $app;
    }
}
