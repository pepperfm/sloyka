<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Example;

use App\DTO\DashboardProps;
use Sloyka\Database\DatabaseModule;
use Sloyka\Frontend\Pages\PageRegistry;
use Sloyka\Session\Lifecycle\SessionConfig;
use Sloyka\Session\SessionModule;
use Sloyka\Types\ContractGenerator;
use Sloyka\Types\Exports\ExportSelection;
use PHPUnit\Framework\TestCase;

final class ApplicationCompositionTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../Fixtures/ApplicationArchitecture';

    public function testOneCompositionRootSupportsMetadataWithoutRuntimeResources(): void
    {
        $loader = require self::ROOT . '/autoload.php';
        try {
            $builder = require self::ROOT . '/bootstrap/app.php';
            $snapshot = $builder->with(
                new DatabaseModule(static fn() => throw new \LogicException('Database must not be resolved.')),
                new SessionModule(new SessionConfig(self::ROOT . '/missing', self::ROOT . '/public')),
            )->declare();

            $this->assertSame([
                ['component' => 'Welcome', 'propsClass' => null],
                ['component' => 'Dashboard', 'propsClass' => DashboardProps::class],
            ], $snapshot->metadataFor('frontend', 'pages'));

            $generator = new ContractGenerator();
            $empty = $generator->generate($snapshot, new ExportSelection([], []));
            $this->assertSame(ContractGenerator::HEADER . "export {};\n", $empty['contracts']);
            $this->assertStringNotContainsString('Dashboard', $empty['pages']);
            $typed = $generator->generate($snapshot, new ExportSelection(
                types: [['class' => DashboardProps::class, 'name' => 'DashboardProps']],
                routes: ['home', 'dashboard'],
                pages: [['component' => 'Dashboard', 'csrf' => false]],
            ));
            $this->assertStringContainsString('name: string', $typed['contracts']);
            $this->assertStringContainsString('"Dashboard": DashboardProps', $typed['pages']);
            $this->assertStringNotContainsString('Welcome', $typed['pages']);
            $this->assertStringContainsString('/dashboard/{name}', $typed['routes']);

            $registry = $builder->build()->get(PageRegistry::class);
            $this->assertSame($snapshot->metadataFor('frontend', 'pages'), $registry->metadata());
            $this->expectException(\LogicException::class);
            $registry->add('Late');
        } finally {
            $loader->unregister();
        }
    }

    public function testLiteralPageCannotBeExportedAsTyped(): void
    {
        $loader = require self::ROOT . '/autoload.php';
        try {
            $builder = require self::ROOT . '/bootstrap/app.php';
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('Literal page cannot be typed');
            new ContractGenerator()->generate($builder->declare(), new ExportSelection(
                types: [],
                routes: [],
                pages: [['component' => 'Welcome', 'csrf' => false]],
            ));
        } finally {
            $loader->unregister();
        }
    }

    public function testDuplicatePageDeclarationIsRejected(): void
    {
        $loader = require self::ROOT . '/autoload.php';
        try {
            $registry = new PageRegistry();
            (require self::ROOT . '/routes/pages.php')($registry);
            $this->expectException(\InvalidArgumentException::class);
            $registry->add('Welcome');
        } finally {
            $loader->unregister();
        }
    }
}
