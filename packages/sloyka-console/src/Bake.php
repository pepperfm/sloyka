<?php

declare(strict_types=1);

namespace Sloyka\Console;

use Composer\InstalledVersions;
use Sloyka\Console\Commands\AiCommands;
use Sloyka\Console\Commands\MakeCommands;
use Sloyka\Console\Commands\MigrationCommands;
use Sloyka\Console\Commands\ServerCommands;
use Sloyka\Console\Commands\TypeCommands;
use Symfony\Component\Console\Application;

/*
 * Optional commands are explicit capabilities, not a live database probe.
 */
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
        $version = InstalledVersions::isInstalled('pepperfm/sloyka-console')
            ? InstalledVersions::getPrettyVersion('pepperfm/sloyka-console')
            : 'dev';
        $app = new Application('Sloyka Bake', $version ?? 'dev');
        ServerCommands::register($app, $root, $vue, $diagnostics);
        AiCommands::register($app, $root);

        $modern = is_file("$root/bootstrap/app.php");

        /* The two-argument API keeps its original command list for existing consumers. */
        if ($types === null ? $vue : (
            $types && ($modern ? is_file("$root/type-exports.php") : is_file("$root/bin/types-generate"))
            && class_exists('Sloyka\Types\ContractGenerator')
        )) {
            TypeCommands::register($app, $root);
        }
        if ($migrations === null ? $vue : (
            $migrations && ($modern ? (
                is_file("$root/config/database.php") && is_file("$root/config/migrations.php")
            ) : is_file("$root/bin/migrate"))
            && class_exists('Doctrine\Migrations\DependencyFactory')
            && class_exists('Sloyka\Database\DatabaseModule')
        )) {
            MigrationCommands::register($app, $root);
        }
        if ($generators) {
            MakeCommands::register($app, $generatorRoot, $vue);
        }

        return $app;
    }
}
