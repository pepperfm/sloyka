<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Console;

use Composer\Autoload\ClassLoader;
use Sloyka\Console\Bake;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\ApplicationTester;

final class BakeTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    private ClassLoader $loader;

    protected function setUp(): void
    {
        $this->loader = new ClassLoader();
        $this->loader->addPsr4('Sloyka\Console\\', self::ROOT . '/packages/sloyka-console/src');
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
        $this->assertFalse($http->get('serve')->getDefinition()->hasOption('debug'));
        $this->assertFalse($vue->get('dev')->getDefinition()->hasOption('debug'));
        $modern = Bake::application(self::ROOT, diagnostics: true);
        $this->assertTrue($modern->get('serve')->getDefinition()->hasOption('debug'));
        $this->assertTrue($modern->get('dev')->getDefinition()->hasOption('debug'));
        $this->assertSame('8000', $http->get('serve')->getDefinition()->getOption('port')->getDefault());
        $this->assertSame('45174', $vue->get('serve')->getDefinition()->getOption('port')->getDefault());
        $this->assertSame('45173', $vue->get('dev')->getDefinition()->getOption('vite-port')->getDefault());
        $this->assertSame('latest', $vue->get('migrate')->getDefinition()->getArgument('version')->getDefault());
        $this->assertTrue($vue->get('migrate')->getDefinition()->hasOption('dry-run'));
        $this->assertTrue($vue->get('types:generate')->getDefinition()->hasOption('check'));
        foreach (['migrate', 'migrate:status', 'migrate:sync', 'types:generate'] as $name) {
            $this->assertFalse($http->has($name));
            $this->assertTrue($vue->has($name));
        }
        $root = self::ROOT . '/sloyka-installer/templates/vue';
        $onlyTypes = Bake::application($root, types: true, migrations: false);
        $onlyMigrations = Bake::application($root, types: false, migrations: true);
        $this->assertTrue($onlyTypes->has('types:generate'));
        $this->assertFalse($onlyTypes->has('migrate'));
        $this->assertFalse($onlyMigrations->has('types:generate'));
        $this->assertTrue($onlyMigrations->has('migrate'));
        $this->assertTrue($onlyMigrations->get('migrate')->getDefinition()->hasOption('allow-no-migration'));
        $this->assertFalse($vue->get('migrate')->getDefinition()->hasOption('allow-no-migration'));
        $missing = Bake::application(self::ROOT, vue: true, types: true, migrations: true);
        $this->assertFalse($missing->has('types:generate'));
        $this->assertFalse($missing->has('migrate'));
    }

    public function testListAndHelpDoNotLoadBootstrapOrDatabase(): void
    {
        $app = Bake::application(self::ROOT . '/sloyka-installer/templates/vue', vue: true, types: true, migrations: true);
        $app->setAutoExit(false);
        $tester = new ApplicationTester($app);
        $this->assertSame(0, $tester->run(['command' => 'list', '--raw' => true], ['interactive' => false]));
        $this->assertStringContainsString('types:generate', $tester->getDisplay());
        $this->assertSame(0, $tester->run(['command' => 'help', 'command_name' => 'migrate'], ['interactive' => false]));
        $this->assertStringContainsString('--dry-run', $tester->getDisplay());
    }
}
