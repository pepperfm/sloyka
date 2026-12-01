<?php

declare(strict_types=1);

namespace Framework\Console\Commands;

use Framework\Console\Generators\PhpScaffold;
use Framework\Console\Generators\ScaffoldWriter;
use Framework\Console\Generators\VueScaffold;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class MakeCommands
{
    public static function register(Application $app, string $root, bool $vue): void
    {
        foreach (array_keys(PhpScaffold::kinds()) as $kind) {
            $app->addCommand((new Command('make:' . $kind))
                ->setDescription('Create a ' . $kind . ' class')
                ->addArgument('name', InputArgument::REQUIRED, 'PascalCase class name, optionally nested')
                ->setCode(static function (InputInterface $input, OutputInterface $output) use ($root, $kind): int {
                    $name = $input->getArgument('name');
                    if (!is_string($name)) {
                        $output->writeln('<error>Invalid generator name.</error>');

                        return 1;
                    }
                    try {
                        $path = PhpScaffold::generate(new ScaffoldWriter($root), $kind, $name);
                    } catch (\InvalidArgumentException | \RuntimeException | \ParseError $error) {
                        $output->writeln('<error>' . $error->getMessage() . '</error>');

                        return 1;
                    }
                    $output->writeln('Created ' . $path);

                    return 0;
                }));
        }
        if ($vue) {
            self::registerPage($app, $root);
        }
    }

    private static function registerPage(Application $app, string $root): void
    {
        $types = $app->has('types:generate');
        $app->addCommand((new Command('make:page'))
            ->setDescription('Create a Vue page component')
            ->addArgument('name', InputArgument::REQUIRED, 'PascalCase page name, optionally nested with /')
            ->setCode(static function (InputInterface $input, OutputInterface $output) use ($root, $types): int {
                $name = $input->getArgument('name');
                if (!is_string($name)) {
                    $output->writeln('<error>Invalid generator name.</error>');

                    return 1;
                }
                try {
                    $page = VueScaffold::generate(new ScaffoldWriter($root), $name);
                } catch (\InvalidArgumentException | \RuntimeException $error) {
                    $output->writeln('<error>' . $error->getMessage() . '</error>');

                    return 1;
                }
                $component = $page['component'];
                $output->writeln('Created ' . $page['path']);
                $output->writeln('routes/pages.php: $pages->add(\'' . $component . '\');');
                $output->writeln('routes/web.php: register a route to a controller returning Page::render(\'' . $component . '\').');
                if ($types) {
                    $output->writeln('For typed props, add a PageProps DTO, register its type in routes/pages.php and select exports in type-exports.php.');
                    $output->writeln('Run php bake types:generate after changing explicit exports.');
                }

                return 0;
            }));
    }
}
