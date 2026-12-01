<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Console;

use Composer\Autoload\ClassLoader;
use Sloyka\Console\Bake;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\ApplicationTester;

final class BakeTest extends TestCase
{
    private ClassLoader $loader;
    private const string ROOT = __DIR__ . '/../../..';

    protected function setUp(): void
    {
        $this->loader = new ClassLoader();
        $this->loader->addPsr4('Sloyka\\Console\\', self::ROOT . '/packages/console/src');
        $this->loader->register();
    }

    protected function tearDown(): void
    {
        $this->loader->unregister();
    }

    public function testLegacyCommandsAndExplicitIndependentCapabilities(): void
    {
        $http = Bake::application(self::ROOT);
        $vue = Bake::application(self::ROOT, vue: true);
        self::assertFalse($http->get('serve')->getDefinition()->hasOption('debug'));
        self::assertFalse($vue->get('dev')->getDefinition()->hasOption('debug'));
        $modern = Bake::application(self::ROOT, diagnostics: true);
        self::assertTrue($modern->get('serve')->getDefinition()->hasOption('debug'));
        self::assertTrue($modern->get('dev')->getDefinition()->hasOption('debug'));
        self::assertSame('8000', $http->get('serve')->getDefinition()->getOption('port')->getDefault());
        self::assertSame('45174', $vue->get('serve')->getDefinition()->getOption('port')->getDefault());
        self::assertSame('45173', $vue->get('dev')->getDefinition()->getOption('vite-port')->getDefault());
        self::assertSame('latest', $vue->get('migrate')->getDefinition()->getArgument('version')->getDefault());
        self::assertTrue($vue->get('migrate')->getDefinition()->hasOption('dry-run'));
        self::assertTrue($vue->get('types:generate')->getDefinition()->hasOption('check'));
        foreach (['migrate', 'migrate:status', 'migrate:sync', 'types:generate'] as $name) {
            self::assertFalse($http->has($name));
            self::assertTrue($vue->has($name));
        }
        $root = self::ROOT . '/installer/templates/vue';
        $onlyTypes = Bake::application($root, types: true, migrations: false);
        $onlyMigrations = Bake::application($root, types: false, migrations: true);
        self::assertTrue($onlyTypes->has('types:generate'));
        self::assertFalse($onlyTypes->has('migrate'));
        self::assertFalse($onlyMigrations->has('types:generate'));
        self::assertTrue($onlyMigrations->has('migrate'));
        self::assertTrue($onlyMigrations->get('migrate')->getDefinition()->hasOption('allow-no-migration'));
        self::assertFalse($vue->get('migrate')->getDefinition()->hasOption('allow-no-migration'));
        $missing = Bake::application(self::ROOT, vue: true, types: true, migrations: true);
        self::assertFalse($missing->has('types:generate'));
        self::assertFalse($missing->has('migrate'));
    }

    public function testListAndHelpDoNotLoadBootstrapOrDatabase(): void
    {
        $app = Bake::application(self::ROOT . '/installer/templates/vue', vue: true, types: true, migrations: true);
        $app->setAutoExit(false);
        $tester = new ApplicationTester($app);
        self::assertSame(0, $tester->run(['command' => 'list', '--raw' => true], ['interactive' => false]));
        self::assertStringContainsString('types:generate', $tester->getDisplay());
        self::assertSame(0, $tester->run(['command' => 'help', 'command_name' => 'migrate'], ['interactive' => false]));
        self::assertStringContainsString('--dry-run', $tester->getDisplay());
    }
}
